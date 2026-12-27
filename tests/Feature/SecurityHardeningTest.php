<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
}
