<?php

namespace Tests\Feature\User;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeacherPagesTest extends TestCase
{
    use RefreshDatabase;

    private SchoolClass $class;

    private SchoolClass $other;

    private User $wali;

    private User $guru;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        $this->travelTo('2027-01-04 09:00'); // Senin
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->wali = $this->teacher('Wali', Role::WaliKelas);
        $this->guru = $this->teacher('Guru');
        $this->class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $this->wali->teacher?->id]);
        $this->other = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-2', 'grade' => 10]);
        $this->class->schedules()->create(['teacher_id' => $this->guru->teacher?->id, 'subject_id' => Subject::create(['name' => 'Fisika'])->id, 'day' => 1, 'period' => 3, 'starts_at' => '09:00', 'ends_at' => '09:45']);
        $user = User::factory()->create(['name' => 'Rudi'])->assignRole(Role::Siswa->value);
        $this->student = $user->student()->create(['nisn' => '0070000001', 'gender' => 'L', 'school_class_id' => $this->class->id]);
    }

    private function teacher(string $name, Role ...$extra): User
    {
        $user = User::factory()->create(['name' => $name])->assignRole(Role::Guru->value, ...array_map(fn ($r) => $r->value, $extra));
        $user->teacher()->create(['nip' => fake()->unique()->numerify('19########')]);

        return $user;
    }

    public function test_teacher_home_lists_todays_lessons()
    {
        $this->actingAs($this->guru)->get(route('beranda'))->assertInertia(fn (Assert $page) => $page
            ->where('teaching.0.class', 'X-1')->where('teaching.0.journal', false)->where('isHomeroom', false));
    }

    public function test_class_attendance_is_for_todays_teacher_and_the_homeroom_only()
    {
        $this->actingAs($this->guru)->get(route('classes.attendance', $this->class))->assertInertia(fn (Assert $page) => $page
            ->where('students.0.name', 'Rudi')->where('students.0.status', null));
        $this->actingAs($this->wali)->get(route('classes.attendance', $this->class))->assertOk();
        $this->actingAs($this->guru)->get(route('classes.attendance', $this->other))->assertForbidden();
        $this->actingAs($this->wali)->get(route('classes.attendance', $this->other))->assertForbidden();
    }

    public function test_homeroom_pages_are_only_for_the_homeroom_teacher()
    {
        foreach (['homeroom', 'homeroom.approvals', 'homeroom.selfies', 'homeroom.recap', 'homeroom.correction', 'homeroom.announcement'] as $route) {
            $this->actingAs($this->wali)->get(route($route))->assertOk();
            $this->actingAs($this->guru)->get(route($route))->assertForbidden();
        }
    }

    public function test_approvals_only_show_requests_from_the_class()
    {
        $this->student->user->leaveRequests()->create(['type' => 'sakit', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-04', 'reason' => 'Demam']);
        $outsider = User::factory()->create()->assignRole(Role::Siswa->value);
        $outsider->student()->create(['nisn' => '0070000002', 'gender' => 'P', 'school_class_id' => $this->other->id]);
        $outsider->leaveRequests()->create(['type' => 'izin', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-04', 'reason' => 'Lain']);

        $this->actingAs($this->wali)->get(route('homeroom.approvals'))->assertInertia(fn (Assert $page) => $page
            ->has('requests', 1)->where('requests.0.name', 'Rudi'));
    }

    public function test_prayer_selfie_and_correction_respect_the_homeroom_boundary()
    {
        Storage::fake('local');
        Storage::disk('local')->put('selfies/x.webp', 'img');
        $prayer = $this->student->prayerAttendances()->create(['date' => '2027-01-04', 'type' => 'dhuha', 'status' => 'hadir', 'recorded_at' => now(), 'photo_path' => 'selfies/x.webp']);

        $this->actingAs($this->wali)->get(route('homeroom.selfies', ['jenis' => 'dhuha']))->assertInertia(fn (Assert $page) => $page
            ->where('items.0.name', 'Rudi')->whereType('items.0.photo', 'string'));

        $url = URL::temporarySignedRoute('prayer-attendance.photo', now()->addMinutes(10), ['prayer' => $prayer]);
        $this->actingAs($this->wali)->get($url)->assertOk();
        $this->actingAs($this->guru)->get($url)->assertForbidden();

        $correct = fn (User $user, string $status) => $this->actingAs($user)->put(route('corrections.prayer'), [
            'student_id' => $this->student->id, 'date' => '2027-01-04', 'type' => 'dzuhur', 'status' => $status, 'reason' => 'Lupa absen',
        ]);
        $correct($this->guru, 'hadir')->assertForbidden();
        $correct($this->wali, 'berhalangan')->assertSessionHasErrors('status');
        $correct($this->wali, 'hadir')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('prayer_attendances', ['student_id' => $this->student->id, 'type' => 'dzuhur', 'status' => 'hadir']);
    }

    public function test_recap_counts_daily_and_prayer_statuses()
    {
        $this->student->user->dailyStatuses()->create(['date' => '2027-01-04', 'status' => 'alpa']);
        $this->student->prayerAttendances()->create(['date' => '2027-01-04', 'type' => 'dhuha', 'status' => 'tidak_sholat']);

        $this->actingAs($this->wali)->get(route('homeroom.recap'))->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.alpa', 1)->where('rows.0.tidak_sholat', 1));
    }

    public function test_schedules_of_a_past_school_year_no_longer_count()
    {
        AcademicYear::query()->update(['is_active' => false]);

        $this->actingAs($this->guru)->get(route('beranda'))->assertInertia(fn (Assert $page) => $page->has('teaching', 0));
        $this->actingAs($this->guru)->get(route('schedule'))->assertInertia(fn (Assert $page) => $page->has('schedules', 0));
        $this->actingAs($this->guru)->get(route('classes.attendance', $this->class))->assertForbidden();
    }
}
