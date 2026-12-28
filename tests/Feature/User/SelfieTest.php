<?php

namespace Tests\Feature\User;

use App\Enums\Role;
use App\Http\Controllers\User\AttendanceController;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SelfieTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $homeroom;

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $this->homeroom = User::factory()->create()->assignRole(Role::WaliKelas->value);
        $this->year = AcademicYear::create(['name' => '2026/2027 Genap', 'starts_on' => '2027-01-04', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create([
            'academic_year_id' => $this->year->id, 'name' => 'X-1', 'grade' => 10,
            'homeroom_teacher_id' => Teacher::create(['user_id' => $this->homeroom->id])->id,
        ]);
        $this->student = User::factory()->create()->assignRole(Role::Siswa->value);
        $this->student->student()->create(['nisn' => '0012345678', 'gender' => 'L', 'school_class_id' => $class->id]);
    }

    private function attendance(string $date): Attendance
    {
        Storage::disk('local')->put("selfies/{$date}.webp", 'foto');

        return $this->student->attendances()->create([
            'date' => $date, 'type' => 'masuk', 'recorded_at' => "{$date} 07:10:00",
            'lat' => -2, 'lng' => 120, 'accuracy_m' => 10, 'distance_to_edge_m' => -5, 'photo_path' => "selfies/{$date}.webp",
        ]);
    }

    public function test_photo_needs_a_signed_url_and_permission()
    {
        $attendance = $this->attendance('2027-01-04');
        $url = AttendanceController::photoUrl($attendance);

        $this->actingAs($this->student)->get(route('attendance.photo', $attendance))->assertForbidden(); // tanpa tanda tangan
        $this->actingAs($this->student)->get($url)->assertOk();
        $this->actingAs($this->homeroom)->get($url)->assertOk();
        $this->actingAs(User::factory()->create()->assignRole(Role::Guru->value))->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole(Role::Siswa->value))->get($url)->assertForbidden();

        Carbon::setTestNow(now()->addMinutes(11));
        $this->actingAs($this->student)->get($url)->assertForbidden();
    }

    public function test_photos_from_previous_semesters_are_purged_but_records_kept()
    {
        $old = $this->attendance('2026-12-15');
        $current = $this->attendance('2027-01-05');
        Storage::disk('local')->put('selfies/kegiatan.webp', 'x');
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler'])->sessions()
            ->create(['date' => '2026-12-15', 'starts_at' => '13:30', 'ends_at' => '15:00'])->attendances()
            ->create(['student_id' => $this->student->student->id, 'recorded_at' => '2026-12-15 13:35:00', 'photo_path' => 'selfies/kegiatan.webp']);

        $this->artisan('presensi:hapus-swafoto')->assertSuccessful();

        Storage::disk('local')->assertMissing('selfies/2026-12-15.webp');
        Storage::disk('local')->assertExists('selfies/2027-01-05.webp');
        Storage::disk('local')->assertMissing('selfies/kegiatan.webp');
        $this->assertNull($activity->refresh()->photo_path);
        $this->assertNull($old->refresh()->photo_path);
        $this->assertNotNull($current->refresh()->photo_path);
        $this->assertDatabaseCount('attendances', 2);
    }
}
