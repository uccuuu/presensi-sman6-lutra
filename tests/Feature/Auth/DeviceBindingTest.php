<?php

namespace Tests\Feature\Auth;

use App\Actions\BindDevice;
use App\Enums\Role;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeviceBindingTest extends TestCase
{
    use RefreshDatabase;

    private function login(User $user, ?string $deviceToken = null)
    {
        $request = $deviceToken ? $this->withCookie(BindDevice::COOKIE, $deviceToken) : $this;

        return $request->post(route('login.store'), ['username' => $user->username, 'password' => 'password']);
    }

    public function test_first_login_registers_the_device()
    {
        $user = User::factory()->create();

        $response = $this->login($user);

        $this->assertAuthenticatedAs($user);
        $response->assertCookie(BindDevice::COOKIE);
        $this->assertSame(1, $user->devices()->count());
    }

    public function test_login_from_the_registered_device_is_allowed()
    {
        $user = User::factory()->create();
        $user->devices()->create(['token_hash' => hash('sha256', 'token-hp-siswa')]);

        $this->login($user, 'token-hp-siswa');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, $user->devices()->count());
    }

    public function test_device_cookie_is_renewed_daily_so_browsers_do_not_drop_it_after_400_days()
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create()->assignRole(Role::Siswa->value);
        $user->devices()->create(['token_hash' => hash('sha256', 'token-hp'), 'label' => 'HP']);
        $open = fn () => $this->actingAs($user)->withCookie(BindDevice::COOKIE, 'token-hp')->get(route('profil'))->assertOk();

        $first = $open()->assertSessionHas('device_cookie_renewed_on', today()->toDateString())->assertCookie(BindDevice::COOKIE, 'token-hp');
        $this->assertEqualsWithDelta(now()->addDays(400)->timestamp, $first->getCookie(BindDevice::COOKIE)?->getExpiresTime(), 60);
        Cookie::flushQueuedCookies(); // antrean cookie bertahan antarpermintaan hanya di dalam tes
        $open()->assertCookieMissing(BindDevice::COOKIE); // cukup sekali sehari
        $this->travel(1)->days();
        $open()->assertCookie(BindDevice::COOKIE, 'token-hp');
    }

    public function test_login_from_another_device_is_rejected_when_limit_is_reached()
    {
        $user = User::factory()->create();
        $user->devices()->create(['token_hash' => hash('sha256', 'token-hp-siswa')]);

        $this->login($user, 'token-hp-lain')->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_admin_can_raise_the_device_limit()
    {
        $user = User::factory()->create(['device_limit' => 2]);
        $user->devices()->create(['token_hash' => hash('sha256', 'token-hp-siswa')]);

        $this->login($user, 'token-hp-kedua');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(2, $user->devices()->count());
    }

    public function test_one_browser_can_be_used_by_different_accounts()
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $first->devices()->create(['token_hash' => hash('sha256', 'token-hp-bersama')]);

        $this->login($second, 'token-hp-bersama');

        $this->assertAuthenticatedAs($second);
    }

    public function test_admins_are_not_bound_to_a_device()
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $admin->devices()->create(['token_hash' => hash('sha256', 'laptop-kantor')]);

        $this->login($admin, 'laptop-rumah')->assertSessionHasNoErrors();
    }

    public function test_every_role_stays_logged_in_after_one_login()
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $student = User::factory()->create()->assignRole(Role::Siswa->value);
        $credentials = fn (User $user) => ['username' => $user->username, 'password' => 'password', 'remember' => 'on'];

        $this->post(route('login.store'), $credentials($admin))->assertCookie(auth()->guard('web')->getRecallerName());
        auth()->logout();
        $this->post(route('login.store'), $credentials($student))->assertCookie(auth()->guard('web')->getRecallerName());
    }

    public function test_removing_a_device_ends_the_sessions_of_that_account()
    {
        config(['session.driver' => 'database']);
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $student = User::factory()->create()->assignRole(Role::Siswa->value);
        $device = $student->devices()->create(['token_hash' => hash('sha256', 'hp-hilang')]);
        DB::table('sessions')->insert(['id' => 'sesi-hp-hilang', 'user_id' => $student->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)->delete(route('panel.accounts.destroy-device', [$student, $device->id]))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-hp-hilang']);
    }

    public function test_login_page_clears_the_encrypted_browser_history()
    {
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])
            ->get(route('login'))->assertJson(['clearHistory' => true, 'encryptHistory' => true]);
    }
}
