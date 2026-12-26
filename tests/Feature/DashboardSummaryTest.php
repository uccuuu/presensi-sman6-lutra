<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\DailyStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_leaders_see_today_summary_and_follow_ups()
    {
        $this->seed(RoleSeeder::class);
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $late = User::factory()->create()->assignRole(Role::Guru->value);
        $absent = User::factory()->create(['name' => 'Siti'])->assignRole(Role::Siswa->value);
        User::factory()->create()->assignRole(Role::Siswa->value);
        DailyStatus::create(['user_id' => $late->id, 'date' => today()->toDateString(), 'status' => 'terlambat', 'late_minutes' => 5]);
        DailyStatus::create(['user_id' => $absent->id, 'date' => today()->toDateString(), 'status' => 'alpa']);
        DailyStatus::create(['user_id' => $absent->id, 'date' => today()->subDay()->toDateString(), 'status' => 'hadir']);

        $this->actingAs($kepsek)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('panel/dashboard')
            ->where('summary.late_today.0.minutes', 5)
            // Kemarin 1 dari 1 hadir, hari ini 1 dari 2 (terlambat dihitung hadir).
            ->where('summary.week.0.percent', 100)
            ->where('summary.week.1.percent', 50)
            ->where('summary.groups.guru.statuses.terlambat', 1)
            ->where('summary.groups.siswa.total', 2)
            ->where('summary.groups.siswa.not_yet', 1)
            ->where('summary.absent_today.0.name', 'Siti'));

        $this->actingAs($late)->get(route('dashboard'))->assertRedirect(route('beranda'));
    }
}
