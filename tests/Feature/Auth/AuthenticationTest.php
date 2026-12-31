<?php

namespace Tests\Feature\Auth;

use App\Actions\BindDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_inactive_users_can_not_authenticate()
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $this->assertGuest();
    }

    public function test_username_is_case_insensitive()
    {
        $user = User::factory()->create(['username' => 'guru01']);

        $this->post(route('login.store'), [
            'username' => 'GURU01',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->username, '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }

    public function test_one_ip_cannot_flood_the_login_with_random_usernames()
    {
        RateLimiter::increment(md5('login127.0.0.1'), amount: 199);

        $this->post(route('login.store'), ['username' => 'acak1', 'password' => 'salah'])->assertSessionHasErrors('username');
        $this->post(route('login.store'), ['username' => 'acak2', 'password' => 'salah'])->assertTooManyRequests();
    }

    public function test_account_is_locked_after_ten_wrong_passwords_from_any_device()
    {
        $user = User::factory()->create();

        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post(route('login.store'), ['username' => $user->username, 'password' => 'salah'.$i]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_wrong_passwords_from_other_devices_do_not_lock_out_the_owners_device()
    {
        $user = User::factory()->create();
        $user->devices()->create(['token_hash' => hash('sha256', 'hp-pemilik')]);
        RateLimiter::increment(User::lockKey($user->username), 3600, 10);
        $login = fn (string $token) => $this->withCookie(BindDevice::COOKIE, $token)
            ->post(route('login.store'), ['username' => $user->username, 'password' => 'password']);

        $login('hp-orang-iseng')->assertSessionHasErrors('username');
        $this->assertGuest();
        $login('hp-pemilik')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }
}
