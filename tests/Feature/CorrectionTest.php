<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $homeroom;

    private User $subjectTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        Carbon::setTestNow('2027-01-06 10:00:00'); // Rabu

        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->homeroom = User::factory()->create()->assignRole([Role::Guru->value, Role::WaliKelas->value]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => Teacher::create(['user_id' => $this->homeroom->id])->id]);

        $this->subjectTeacher = User::factory()->create()->assignRole(Role::Guru->value);
        $teacher = Teacher::create(['user_id' => $this->subjectTeacher->id]);
        $class->schedules()->create(['teacher_id' => $teacher->id, 'subject_id' => Subject::create(['name' => 'Matematika'])->id, 'day' => 3, 'period' => 1, 'starts_at' => '07:30', 'ends_at' => '08:15']);

        $this->student = User::factory()->create()->assignRole(Role::Siswa->value);
        $this->student->student()->create(['nisn' => '0012345678', 'gender' => 'L', 'school_class_id' => $class->id]);
        $this->student->dailyStatuses()->create(['date' => '2027-01-06', 'status' => 'alpa']);
    }

    private function correct(User $by, array $overrides = [])
    {
        return $this->actingAs($by)->put(route('corrections.daily'), array_merge([
            'user_id' => $this->student->id, 'date' => '2027-01-06', 'status' => 'hadir', 'reason' => 'Lupa absen, hadir di kelas',
        ], $overrides));
    }

    public function test_subject_teacher_corrects_todays_status_with_a_trail()
    {
        $this->correct($this->subjectTeacher)->assertSessionHasNoErrors();

        $status = $this->student->dailyStatuses()->firstOrFail();
        $this->assertSame(['hadir', 'koreksi', $this->subjectTeacher->id], [$status->status, $status->source, $status->corrected_by]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'koreksi', 'causer_id' => $this->subjectTeacher->id]);
    }

    public function test_subject_teacher_cannot_correct_other_days()
    {
        $this->correct($this->subjectTeacher, ['date' => '2027-01-05'])->assertForbidden();
    }

    public function test_homeroom_teacher_corrects_any_day_and_reason_is_required()
    {
        $this->correct($this->homeroom, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->correct($this->homeroom, ['date' => '2027-01-04', 'status' => 'sakit'])->assertSessionHasNoErrors();
        $this->correct($this->homeroom, ['date' => '2027-01-03'])->assertSessionHasErrors('date'); // Minggu
    }

    public function test_unrelated_teachers_and_students_cannot_correct()
    {
        $this->correct(User::factory()->create()->assignRole(Role::Guru->value))->assertForbidden();
        $this->correct($this->student)->assertForbidden();
    }

    public function test_corrections_survive_automatic_recalculation()
    {
        $this->correct($this->homeroom, ['status' => 'izin'])->assertSessionHasNoErrors();
        $this->artisan('presensi:tandai-alpa');

        $this->assertSame('izin', $this->student->dailyStatuses()->value('status'));
    }

    public function test_coach_corrects_activity_attendance()
    {
        $coach = User::factory()->create()->assignRole(Role::Pembina->value);
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id]);
        $activity->members()->attach($this->student->student->id);
        $session = $activity->sessions()->create(['date' => '2027-01-06', 'starts_at' => '14:00', 'ends_at' => '15:00']);
        $payload = ['student_id' => $this->student->student->id, 'status' => 'izin', 'reason' => 'Lomba'];

        $this->actingAs($coach)->put(route('corrections.activity', $session), $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->homeroom)->put(route('corrections.activity', $session), $payload)->assertForbidden();

        $this->assertSame('izin', $session->attendances()->value('status'));
    }
}
