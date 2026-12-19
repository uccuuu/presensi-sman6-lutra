<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_without_two_factor_is_sent_to_security_page()
    {
        $admin = User::factory()->create()->assignRole(Role::Admin->value);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertRedirect(route('security.edit'));
    }

    public function test_admin_with_two_factor_can_use_the_app()
    {
        $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::SuperAdmin->value);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }

    public function test_other_roles_do_not_need_two_factor()
    {
        $teacher = User::factory()->create()->assignRole(Role::Guru->value);

        $this->actingAs($teacher)->get(route('dashboard'))->assertOk();
    }
}
