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
        $this->super = User::factory()->create(['name' => 'Operator'])->assignRole(Role::SuperAdmin->value);
    }

    public function test_super_admin_lists_and_creates_admin_accounts()
    {
        User::factory()->create(['name' => 'Kepsek'])->assignRole(Role::KepalaSekolah->value, Role::Guru->value);
        User::factory()->create(['name' => 'Siswa'])->assignRole(Role::Siswa->value);

        $this->actingAs($this->super)->get(route('panel.admins.index'))
            ->assertInertia(fn ($page) => $page->component('panel/admins')
                ->has('users', 2)
                ->where('users.0.role', 'super_admin')
                ->where('users.1.role', 'kepala_sekolah'));

        $this->actingAs($this->super)->post(route('panel.admins.store'), [
            'name' => 'Admin TU', 'identifier' => '198504122010011005', 'role' => 'admin',
        ])->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.credentials');

        $admin = User::where('username', '198504122010011005')->firstOrFail();
        $this->assertTrue($admin->hasRole(Role::Admin->value));
        $this->assertNull($admin->teacher);
        $this->assertNull($admin->initial_password);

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

        $other = User::factory()->create()->assignRole(Role::SuperAdmin->value);
        $this->actingAs($this->super)->put(route('panel.admins.role', $other), ['role' => 'admin'])->assertForbidden();

        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $this->actingAs($admin)->put(route('panel.admins.role', $kepsek), ['role' => 'kepala_sekolah'])->assertForbidden();
    }

    public function test_admin_renames_the_principal_but_not_other_admins()
    {
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $guru = User::factory()->create()->assignRole(Role::Guru->value);

        $this->actingAs($admin)->put(route('panel.admins.rename', $kepsek), ['name' => 'Drs. Arif, M.Pd.'])->assertSessionHasNoErrors();
        $this->assertSame('Drs. Arif, M.Pd.', $kepsek->fresh()?->name);
        foreach ([$admin, $this->super, $guru] as $target) {
            $this->actingAs($admin)->put(route('panel.admins.rename', $target), ['name' => 'X'])->assertForbidden();
        }
        $this->actingAs($this->super)->put(route('panel.admins.rename', $admin), ['name' => 'Admin TU'])->assertSessionHasNoErrors();
        $this->actingAs($kepsek)->put(route('panel.admins.rename', $admin), ['name' => 'X'])->assertForbidden();
    }

    public function test_admin_creates_one_principal_only()
    {
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $old = User::factory()->create(['name' => 'Kepsek lama'])->assignRole(Role::KepalaSekolah->value);
        $store = fn (string $id, string $role = 'kepala_sekolah') => $this->actingAs($admin)
            ->post(route('panel.admins.store'), ['name' => 'Kepsek baru', 'identifier' => $id, 'role' => $role]);

        $this->actingAs($admin)->get(route('panel.admins.index'))->assertInertia(fn ($page) => $page
            ->where('canManageAdmins', false)->has('users', 1)->where('users.0.name', 'Kepsek lama'));
        $store('admin2', 'admin')->assertSessionHasErrors('role');
        $store('kepsek2')->assertSessionHasErrors('role');

        $this->actingAs($admin)->put(route('panel.accounts.update', $old), ['is_active' => false])->assertSessionHasNoErrors();
        $store('kepsek2')->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.credentials');
        $this->assertTrue(User::where('username', 'kepsek2')->firstOrFail()->hasRole(Role::KepalaSekolah->value));

        // Akun lama tidak bisa diaktifkan lagi selama yang baru aktif, termasuk lewat Super Admin.
        $this->actingAs($admin)->put(route('panel.accounts.update', $old), ['is_active' => true])->assertSessionHasErrors('role');
        $this->assertFalse($old->fresh()?->is_active);
        $this->actingAs($this->super)->put(route('panel.admins.role', $admin), ['role' => 'kepala_sekolah'])->assertSessionHasErrors('role');
    }

    public function test_principal_only_resets_the_password_of_admins()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $admin = User::factory()->create(['name' => 'Admin TU'])->assignRole(Role::Admin->value);
        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $both = User::factory()->create()->assignRole([Role::Admin->value, Role::SuperAdmin->value]);

        $this->actingAs($kepsek)->get(route('panel.admins.index'))->assertInertia(fn ($page) => $page
            ->where('passwordOnly', true)->where('canManageAdmins', false)->has('users', 1)->where('users.0.name', 'Admin TU'));
        $old = $admin->password;
        $this->actingAs($kepsek)->put(route('panel.accounts.reset-password', $admin))->assertSessionHasNoErrors();
        $this->assertNotSame($old, $admin->refresh()->password);
        $this->assertDatabaseHas('activity_log', ['description' => 'Sandi Admin TU direset', 'causer_id' => $kepsek->id]);

        foreach ([$this->super, $both, $guru, $kepsek] as $target) {
            $this->actingAs($kepsek)->put(route('panel.accounts.reset-password', $target))->assertForbidden();
        }
        $this->actingAs($kepsek)->delete(route('panel.accounts.reset-devices', $admin))->assertForbidden();
        $this->actingAs($kepsek)->put(route('panel.accounts.update', $admin), ['is_active' => false])->assertForbidden();
        $this->actingAs($kepsek)->post(route('panel.admins.store'), ['name' => 'X', 'identifier' => 'x1', 'role' => 'admin'])->assertForbidden();
        $this->actingAs($guru)->put(route('panel.accounts.reset-password', $admin))->assertForbidden();
        $this->actingAs($guru)->get(route('panel.admins.index'))->assertForbidden();
    }
}
