<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->super = User::factory()->withTwoFactor()->create(['name' => 'Operator'])->assignRole(Role::SuperAdmin->value);
    }

    public function test_super_admin_lists_and_creates_admin_accounts()
    {
        User::factory()->create(['name' => 'Kepsek'])->assignRole(Role::KepalaSekolah->value, Role::Guru->value);
        User::factory()->create(['name' => 'Siswa'])->assignRole(Role::Siswa->value);

        $this->actingAs($this->super)->get(route('panel.admins.index'))
            ->assertInertia(fn ($page) => $page->component('panel/admins')
                ->has('users', 2)
                ->where('users.0.role', 'super_admin')
                ->where('users.0.two_factor', true)
                ->where('users.1.role', 'kepala_sekolah'));

        $this->actingAs($this->super)->post(route('panel.admins.store'), [
            'name' => 'Admin TU', 'identifier' => '198504122010011005', 'role' => 'admin',
        ])->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.credentials');

        $admin = User::where('username', '198504122010011005')->firstOrFail();
        $this->assertTrue($admin->hasRole(Role::Admin->value));
        $this->assertNull($admin->teacher);
        $this->assertTrue($admin->must_change_password);

        $this->actingAs($this->super)->post(route('panel.admins.store'), [
            'name' => 'X', 'identifier' => 'baru', 'role' => 'super_admin',
        ])->assertSessionHasErrors('role');
    }

    public function test_role_swap_keeps_other_roles_and_super_admin_is_protected()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value, Role::Guru->value);

        $this->actingAs($this->super)->put(route('panel.admins.role', $kepsek), ['role' => 'admin'])->assertSessionHasNoErrors();
        $kepsek->refresh();
        $this->assertTrue($kepsek->hasRole(Role::Admin->value));
        $this->assertTrue($kepsek->hasRole(Role::Guru->value));
        $this->assertFalse($kepsek->hasRole(Role::KepalaSekolah->value));

        $other = User::factory()->withTwoFactor()->create()->assignRole(Role::SuperAdmin->value);
        $this->actingAs($this->super)->put(route('panel.admins.role', $other), ['role' => 'admin'])->assertForbidden();

        $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
        $this->actingAs($admin)->get(route('panel.admins.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('panel.admins.store'), ['name' => 'X', 'identifier' => 'x1', 'role' => 'admin'])->assertForbidden();
    }
}
