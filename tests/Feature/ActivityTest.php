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

    public function test_sessions_repeat_weekly_and_can_be_removed_together()
    {
        $this->travelTo('2027-01-04 08:00');
        $coach = User::factory()->create()->assignRole(Role::Pembina->value);
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id]);
        CalendarEvent::create(['date' => '2027-01-22', 'type' => 'libur', 'description' => 'Libur']);
        $add = fn (Activity $to, array $data = []) => $this->actingAs($this->admin)->post(route('panel.activities.sessions.store', $to), ['date' => '2027-01-08', 'starts_at' => '14:00', 'ends_at' => '15:00', ...$data]);
        $dates = fn (Activity $of) => $of->sessions()->orderBy('date')->get()->map(fn ($session) => $session->date->toDateString())->all();

        $add($activity, ['repeat_until' => '2027-01-01'])->assertSessionHasErrors('repeat_until');
        $add($activity, ['repeat_until' => '2029-01-01'])->assertSessionHasErrors('repeat_until');
        $add($activity, ['date' => '2027-01-15'])->assertSessionHasNoErrors();
        $add($activity, ['date' => '2027-01-15'])->assertSessionHasErrors('date');
        $add($activity, ['repeat_until' => '2027-02-28'])->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast.message', '6 sesi ditambahkan. 2 tanggal dilewati karena hari libur atau sesinya sudah ada.');
        $this->assertSame(['2027-01-08', '2027-01-15', '2027-01-29', '2027-02-05', '2027-02-12', '2027-02-19', '2027-02-26'], $dates($activity));

        // Pembina melihat sesi hari ini dan tiga sesi berikutnya, bukan yang paling jauh.
        $this->travelTo('2027-01-08 14:30');
        $this->actingAs($coach)->get(route('panel.my-activities.index'))->assertInertia(fn ($page) => $page->has('sessions', 4)->where('session.date', '2027-01-08')->where('sessions.0.date', '2027-02-05'));

        $other = $activity->sessions()->create(['date' => '2027-02-09', 'starts_at' => '14:00', 'ends_at' => '15:00']);
        $from = $activity->sessions()->where('date', '2027-01-29')->firstOrFail();
        $this->actingAs($this->admin)->delete(route('panel.activities.sessions.destroy', $from), ['following' => true])->assertSessionHas('inertia.flash_data.toast.message', '5 sesi dihapus.');
        $this->assertSame(['2027-01-08', '2027-01-15', $other->date->toDateString()], $dates($activity));

        // Kokurikuler hanya di tanggal yang ditandai.
        $project = Activity::create(['name' => 'Projek', 'type' => 'kokurikuler']);
        $add($project, ['repeat_until' => '2027-01-31'])->assertSessionHasErrors('date');
        CalendarEvent::create(['date' => '2027-01-29', 'type' => 'kokurikuler', 'description' => 'Projek']);
        $add($project, ['repeat_until' => '2027-01-31'])->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-29'], $dates($project));
    }
}
