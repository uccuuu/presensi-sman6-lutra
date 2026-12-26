<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_all_targets_with_recipient_counts_and_sent_list()
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = $year->classes()->create(['name' => 'X-1', 'grade' => 10]);
        $student = User::factory()->create()->assignRole(Role::Siswa->value);
        $student->student()->create(['nisn' => '0071234567', 'gender' => 'L', 'school_class_id' => $class->id]);
        $announcement = new Announcement(['target_type' => 'kelas', 'target_id' => $class->id, 'title' => 'Buku paket', 'body' => 'Isi']);
        $announcement->author()->associate($admin)->save();

        $this->actingAs($admin)->get(route('panel.announcements.index'))
            ->assertInertia(fn ($page) => $page->component('panel/announcements')
                ->where('schoolWide', true)
                ->where('everyone', 2)
                ->where('grades.0.count', 1)
                ->where('classes.0.name', 'X-1')
                ->where('sent.0.target', 'Kelas X-1'));
    }

    public function test_coach_only_sees_own_activities_and_students_are_forbidden()
    {
        $this->seed(RoleSeeder::class);
        $coach = User::factory()->create()->assignRole(Role::Pembina->value);
        $other = User::factory()->create()->assignRole(Role::Pembina->value);
        Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id]);
        Activity::create(['name' => 'PMR', 'type' => 'ekstrakurikuler', 'coach_id' => $other->id]);

        $this->actingAs($coach)->get(route('panel.announcements.index'))
            ->assertInertia(fn ($page) => $page->where('schoolWide', false)
                ->has('classes', 0)
                ->has('activities', 1)
                ->where('activities.0.name', 'Pramuka'));

        $student = User::factory()->create()->assignRole(Role::Siswa->value);
        $this->actingAs($student)->get(route('panel.announcements.index'))->assertForbidden();
    }
}
