<?php

namespace Tests\Feature;

use App\Actions\CreatePerson;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\CalendarEvent;
use App\Models\PromotionPeriod;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_security_headers_and_every_inline_script_carries_the_csp_nonce()
    {
        $response = $this->get(route('login'))->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeaderMissing('X-Powered-By');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([^']+)'/", $csp);
        preg_match("/'nonce-([^']+)'/", $csp, $nonce);

        // Skrip tanpa src (inline) wajib ber-nonce; data halaman Inertia (application/json) tidak dijalankan browser.
        preg_match_all('/<script(?![^>]*\bsrc=)(?![^>]*application\/json)([^>]*)>/', (string) $response->getContent(), $inline);
        $this->assertNotEmpty($inline[1]);
        foreach ($inline[1] as $attributes) {
            $this->assertStringContainsString('nonce="'.$nonce[1].'"', $attributes);
        }
    }

    public function test_sql_injection_on_login_and_search_is_treated_as_plain_text()
    {
        $user = User::factory()->create(['username' => 'andi']);

        foreach (["' OR '1'='1", "andi' --", "andi'; DROP TABLE users; --", '" OR 1=1 #'] as $payload) {
            $this->post(route('login.store'), ['username' => $payload, 'password' => $payload])->assertSessionHasErrors();
            $this->assertGuest();
        }
        $this->assertModelExists($user);

        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $this->actingAs($admin)->get(route('panel.staff.index', ['q' => "' OR 1=1 --"]))
            ->assertOk()->assertInertia(fn ($page) => $page->where('people.total', 0));
    }

    public function test_deactivated_account_is_logged_out_on_the_next_request()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->forceFill(['is_active' => false])->save();
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_changing_password_ends_other_sessions()
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'sesi-lain', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->put(route('user-password.update'), [
            'current_password' => 'password', 'password' => 'sandibaru2027', 'password_confirmation' => 'sandibaru2027',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lain']);
    }

    public function test_error_pages_carry_security_headers_too()
    {
        $this->get('/tidak-ada')->assertNotFound()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_private_files_are_not_served_by_url()
    {
        Storage::disk('local')->put('leave-attachments/uji.txt', 'rahasia');
        $this->get('/storage/leave-attachments/uji.txt')->assertNotFound();
        Storage::disk('local')->delete('leave-attachments/uji.txt');
    }

    public function test_shared_props_expose_only_the_needed_user_fields()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('notifications.index'))->assertInertia(fn ($page) => $page
            ->where('auth.user', ['id' => $user->id, 'name' => $user->name, 'username' => $user->username, 'email' => $user->email, 'avatar' => null]));
    }

    public function test_student_cannot_open_other_students_photos()
    {
        $this->seed(RoleSeeder::class);
        Storage::fake('local')->put('avatars/a.webp', 'x');
        $owner = User::factory()->create()->assignRole(Role::Siswa->value);
        $owner->forceFill(['avatar_path' => 'avatars/a.webp'])->save();

        $this->actingAs($owner)->get(route('users.photo', $owner))->assertOk();
        $this->actingAs(User::factory()->create()->assignRole(Role::Guru->value))->get(route('users.photo', $owner))->assertOk();
        $this->actingAs(User::factory()->create()->assignRole(Role::Siswa->value))->get(route('users.photo', $owner))->assertForbidden();
    }

    public function test_outside_coach_only_sees_photos_of_own_members()
    {
        $this->seed(RoleSeeder::class);
        Storage::fake('local')->put('avatars/a.webp', 'x');
        $coach = User::factory()->create()->assignRole(Role::Pembina->value);
        $member = User::factory()->create()->assignRole(Role::Siswa->value);
        $member->forceFill(['avatar_path' => 'avatars/a.webp'])->save();
        $student = Student::create(['user_id' => $member->id, 'nisn' => '0012345678', 'gender' => 'L']);
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id]);

        $this->actingAs($coach)->get(route('users.photo', $member))->assertForbidden();
        $activity->members()->attach($student);
        $this->actingAs($coach)->get(route('users.photo', $member))->assertOk();
    }

    public function test_principal_account_starts_with_a_random_password_that_is_not_stored()
    {
        [$password, $fields] = CreatePerson::passwordFor(Role::KepalaSekolah, 'Muhammad Arif');
        $this->assertSame(10, strlen($password));
        $this->assertStringStartsNotWith('muha', strtolower($password));
        $this->assertNull($fields['initial_password']);
    }

    public function test_admin_reset_unlocks_a_locked_account()
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create()->assignRole(Role::Guru->value);
        RateLimiter::increment(User::lockKey($user->username), 3600, 10);
        $this->assertTrue(RateLimiter::tooManyAttempts(User::lockKey($user->username), 10));

        $this->actingAs(User::factory()->create()->assignRole(Role::Admin->value))
            ->put(route('panel.accounts.reset-password', $user))->assertSessionHasNoErrors();
        $this->assertFalse(RateLimiter::tooManyAttempts(User::lockKey($user->username), 10));
    }

    public function test_malformed_input_is_rejected_instead_of_crashing()
    {
        $this->post(route('login.store'), ['username' => ['a' => 'b'], 'password' => ['x']])->assertSessionHasErrors();
        $this->assertGuest();

        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $this->actingAs($admin)->get(route('panel.reports.attendance', ['group' => 'guru', 'from' => 'bukan-tanggal', 'to' => 'x']))
            ->assertSessionHasErrors('from');
    }

    /** Rute panel baru yang lupa diberi pemeriksaan hak akses langsung gagal di sini. */
    public function test_every_panel_route_rejects_roles_without_access()
    {
        $this->seed(RoleSeeder::class);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $teacher = User::factory()->create()->teacher()->create(['nip' => '1']);
        $period = PromotionPeriod::create(['from_year_id' => $year->id, 'to_year_id' => $year->id, 'opened_by' => $teacher->user_id]);
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler']);
        $subject = Subject::create(['name' => 'Fisika']);
        $parameters = [
            'user' => $teacher->user_id, 'class' => $class->id, 'year' => $year->id, 'kind' => 'siswa', 'part' => 'ttd', 'device' => 1,
            'activity' => $activity->id, 'subject' => $subject->id,
            'session' => $activity->sessions()->create(['date' => '2027-01-09', 'starts_at' => '14:00', 'ends_at' => '15:00'])->id,
            'event' => CalendarEvent::create(['date' => '2027-01-01', 'type' => 'libur', 'description' => 'Libur'])->id,
            'schedule' => $class->schedules()->create(['teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'day' => 1, 'period' => 1, 'starts_at' => '07:30', 'ends_at' => '08:15'])->id,
            'promotionClass' => $period->classes()->create(['school_class_id' => $class->id])->id,
        ];
        $allowed = [
            Role::Pembina->value => ['panel.announcements.index', 'panel.my-activities.index'],
        ];
        $this->withoutMiddleware(ThrottleRequests::class);

        $routes = collect(Route::getRoutes()->getRoutesByName())->filter(fn ($route, string $name) => str_starts_with($name, 'panel.'));
        $this->assertGreaterThan(40, $routes->count());

        foreach ([Role::Siswa, Role::Osis, Role::Guru, Role::WaliKelas, Role::Pegawai, Role::Pembina] as $role) {
            $user = User::factory()->create()->assignRole($role->value);
            foreach ($routes->except($allowed[$role->value] ?? []) as $name => $route) {
                $url = route($name, array_intersect_key($parameters, array_flip($route->parameterNames())));
                // Unduhan rekap memeriksa hak setelah tahu rekap mana yang diminta.
                $data = $name === 'panel.reports.attendance' ? ['group' => 'guru', 'from' => '2027-01-01', 'to' => '2027-01-02'] : [];
                $status = $this->actingAs($user)->call($route->methods()[0], $url, $data)->getStatusCode();
                $this->assertSame(403, $status, "{$role->value} mendapat {$status} di {$name}");
            }
        }
    }

    public function test_error_pages_are_in_indonesian()
    {
        $this->get('/tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan')->assertDontSee('Not Found');
    }
}
