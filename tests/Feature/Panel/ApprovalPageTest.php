<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_pending_requests_from_staff_and_teachers_only()
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
        $staff = User::factory()->create(['name' => 'Rosmiati'])->assignRole(Role::Pegawai->value);
        $student = User::factory()->create()->assignRole(Role::Siswa->value);
        $student->student()->create(['nisn' => '0071234567', 'gender' => 'L']);
        foreach ([$staff, $student] as $user) {
            $user->leaveRequests()->create(['type' => 'sakit', 'starts_on' => today(), 'ends_on' => today(), 'reason' => 'Demam']);
        }

        $this->actingAs($admin)->get(route('panel.approvals.index'))
            ->assertInertia(fn ($page) => $page->component('panel/approvals')
                ->has('requests', 1)
                ->where('requests.0.name', 'Rosmiati')
                ->where('requests.0.role', 'Pegawai'));

        $this->actingAs($staff)->get(route('panel.approvals.index'))->assertForbidden();
    }
}
