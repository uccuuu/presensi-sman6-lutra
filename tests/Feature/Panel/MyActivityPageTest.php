<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyActivityPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_coach_sees_own_activity_sessions_and_attendance()
    {
        $this->seed(RoleSeeder::class);
        $this->travelTo('2027-01-08 14:00');
        $coach = User::factory()->create()->assignRole(Role::Pembina->value);
        $other = User::factory()->create()->assignRole(Role::Pembina->value);
        $student = User::factory()->create(['name' => 'Andi'])->assignRole(Role::Siswa->value);
        $member = $student->student()->create(['nisn' => '0071234567', 'gender' => 'L']);
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id]);
        Activity::create(['name' => 'PMR', 'type' => 'ekstrakurikuler', 'coach_id' => $other->id]);
        $activity->members()->attach($member->id);
        $session = $activity->sessions()->create(['date' => '2027-01-08', 'starts_at' => '13:30', 'ends_at' => '15:00']);
        $session->attendances()->create(['student_id' => $member->id, 'status' => 'hadir', 'recorded_at' => '2027-01-08 13:35']);

        $this->actingAs($coach)->get(route('dashboard'))->assertRedirect(route('panel.my-activities.index'));
        $this->actingAs($coach)->get(route('panel.my-activities.index'))
            ->assertInertia(fn ($page) => $page->component('panel/my-activities')
                ->has('activities', 1)
                ->where('session.state', 'dibuka')
                ->where('attendance.0.name', 'Andi')
                ->where('attendance.0.time', '13:35'));

        $this->actingAs($student)->get(route('panel.my-activities.index'))->assertForbidden();
    }
}
