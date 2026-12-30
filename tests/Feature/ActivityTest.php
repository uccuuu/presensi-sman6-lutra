<?php

namespace Tests\Feature;

use App\Actions\BindDevice;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\AttendanceArea;
use App\Models\CalendarEvent;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
        AttendanceArea::create([
            'base_geojson' => ['type' => 'Polygon', 'coordinates' => [[[120, -2], [120.001, -2], [120.001, -2.001], [120, -2.001], [120, -2]]]],
            'accuracy_limit_m' => 50,
        ]);
    }

    private function student(): User
    {
        $user = User::factory()->create()->assignRole(Role::Siswa->value);
        $user->student()->create(['nisn' => fake()->unique()->numerify('00########'), 'gender' => 'L']);
        $user->devices()->create(['token_hash' => hash('sha256', 'hp-'.$user->id)]);

        return $user;
    }

    public function test_admin_manages_activities_members_and_sessions()
    {
        $coach = User::factory()->create()->assignRole(Role::Pembina->value);
        $member = $this->student();

        $this->actingAs($this->admin)->post(route('panel.activities.store'), ['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id])
            ->assertSessionHasNoErrors();
        $activity = Activity::firstOrFail();

        $this->actingAs($this->admin)->put(route('panel.activities.members', $activity), ['student_ids' => [$member->student->id]])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.activities.sessions.store', $activity), ['date' => '2027-01-09', 'starts_at' => '14:00', 'ends_at' => '15:00'])
            ->assertSessionHasNoErrors();

        $this->assertSame([$member->student->id], $activity->members()->pluck('students.id')->all());
        $this->assertSame(1, $activity->sessions()->count());

        $this->travelTo('2027-01-09 14:30');
        $this->actingAs($this->admin)->get(route('panel.activities.index'))
            ->assertInertia(fn ($page) => $page->component('panel/activities')
                ->where('selected', $activity->id)
                ->where('activities.0.members_count', 1)
                ->where('sessions.0.state', 'dibuka'));
        $this->actingAs($coach)->get(route('panel.activities.index'))->assertForbidden();
    }

    public function test_coach_must_be_an_active_member_of_staff()
    {
        $teacher = User::factory()->create(['is_active' => false])->assignRole(Role::Guru->value);

        $this->actingAs($this->admin)->post(route('panel.activities.store'), ['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $teacher->id])
            ->assertSessionHasErrors('coach_id');
    }

    public function test_admin_deletes_activities_and_sessions_without_attendance_records()
    {
        $activity = Activity::create(['name' => 'Salah ketik', 'type' => 'ekstrakurikuler']);
        [$used, $empty] = array_map(fn (string $date) => $activity->sessions()->create(['date' => $date, 'starts_at' => '14:00', 'ends_at' => '15:00']), ['2027-01-09', '2027-01-16']);
        $student = User::factory()->create()->assignRole(Role::Siswa->value)->student()->create(['nisn' => '0099887766', 'gender' => 'L']);
        $record = $used->attendances()->create(['student_id' => $student->id, 'status' => 'hadir']);

        $this->actingAs($this->admin)->delete(route('panel.activities.sessions.destroy', $empty));
        $this->actingAs($this->admin)->delete(route('panel.activities.sessions.destroy', $used))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->actingAs($this->admin)->delete(route('panel.activities.destroy', $activity))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->assertSame([$used->id], $activity->sessions()->pluck('id')->all());

        $record->delete();
        $this->actingAs($this->admin)->delete(route('panel.activities.destroy', $activity))->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertModelMissing($activity);
    }

    public function test_co_curricular_sessions_need_a_calendar_date()
    {
        $activity = Activity::create(['name' => 'P5', 'type' => 'kokurikuler']);
        $session = ['date' => '2027-01-15', 'starts_at' => '08:00', 'ends_at' => '10:00'];

        $this->actingAs($this->admin)->post(route('panel.activities.sessions.store', $activity), $session)->assertSessionHasErrors('date');

        CalendarEvent::create(['date' => '2027-01-15', 'type' => 'kokurikuler', 'description' => 'P5']);
        $this->actingAs($this->admin)->post(route('panel.activities.sessions.store', $activity), $session)->assertSessionHasNoErrors();
    }

    public function test_non_admins_cannot_manage_activities()
    {
        $this->actingAs($this->student())->post(route('panel.activities.store'), ['name' => 'X', 'type' => 'ekstrakurikuler'])->assertForbidden();
    }

    public function test_members_attend_only_during_the_session()
    {
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler']);
        $session = $activity->sessions()->create(['date' => '2027-01-10', 'starts_at' => '14:00', 'ends_at' => '15:00']); // Minggu
        $member = $this->student();
        $activity->members()->attach($member->student->id);

        $attend = fn (User $user) => $this->actingAs($user)->withCookie(BindDevice::COOKIE, 'hp-'.$user->id)
            ->post(route('activity-attendance.store', $session), ['lat' => -2.0005, 'lng' => 120.0005, 'accuracy' => 10, 'photo' => UploadedFile::fake()->image('s.jpg')]);

        Carbon::setTestNow('2027-01-10 13:30:00');
        $attend($member)->assertSessionHasErrors('attendance');

        Carbon::setTestNow('2027-01-10 14:20:00');
        $attend($member)->assertSessionHasNoErrors();
        $attend($member)->assertSessionHasErrors('attendance');
        $attend($this->student())->assertForbidden();

        $this->assertSame(1, $session->attendances()->count());
    }
}
