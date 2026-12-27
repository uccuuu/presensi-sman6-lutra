<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ForcePasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_accounts_are_redirected_to_change_password()
    {
        $user = User::factory()->create(['must_change_password' => true]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertRedirect(route('password.change'));

        $this->actingAs($user)->get(route('password.change'))->assertOk();
    }

    public function test_changing_password_clears_the_flag()
    {
        $user = User::factory()->create(['must_change_password' => true]);

        $this->actingAs($user)
            ->put(route('user-password.update'), [
                // Baru saja masuk dengan sandi ini, jadi tidak diminta lagi.
                'password' => 'kata-sandi-baru-123',
                'password_confirmation' => 'kata-sandi-baru-123',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('kata-sandi-baru-123', $user->password));
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_users_who_changed_password_are_sent_to_dashboard()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('password.change'))
            ->assertRedirect(route('dashboard'));
    }
}
