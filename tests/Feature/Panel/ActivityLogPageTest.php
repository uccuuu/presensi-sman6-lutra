<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_filters_activity_log_by_kind()
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->withTwoFactor()->create(['name' => 'Nurhayati'])->assignRole(Role::Admin->value);
        activity('akun')->causedBy($admin)->log('Reset perangkat akun Siti');
        activity('pengaturan')->causedBy($admin)->log('Waktu sholat diperbarui');

        $this->actingAs($admin)->get(route('panel.activity-log.index', ['jenis' => 'akun']))
            ->assertInertia(fn ($page) => $page->component('panel/activity-log')
                ->where('logs.total', 1)
                ->where('logs.data.0.user', 'Nurhayati')
                ->where('kinds', ['akun', 'pengaturan']));

        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $this->actingAs($kepsek)->get(route('panel.activity-log.index'))->assertForbidden();
    }
}
