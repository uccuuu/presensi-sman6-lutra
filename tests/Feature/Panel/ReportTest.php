<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\DailyStatus;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\AttendanceReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function day(User $user, string $date, string $status, ?int $late = null): void
    {
        DailyStatus::create(['user_id' => $user->id, 'date' => $date, 'status' => $status, 'late_minutes' => $late]);
    }

    public function test_rows_count_statuses_and_late_minutes()
    {
        $guru = User::factory()->create(['name' => 'Bu Rina', 'username' => '1980'])->assignRole(Role::Guru->value);
        $this->day($guru, '2027-01-04', 'terlambat', 12);
        $this->day($guru, '2027-01-05', 'cepat_pulang', 3);
        $this->day($guru, '2027-01-06', 'sakit');
        $this->day($guru, '2027-01-07', 'hadir');
        $this->day($guru, '2027-02-01', 'alpa');

        [$row] = AttendanceReport::rows(collect([$guru]), Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'), 'nip');

        $this->assertSame(['hadir' => 1, 'terlambat' => 2, 'cepat_pulang' => 1, 'sakit' => 1, 'alpa' => 0, 'menit_terlambat' => 15],
            array_intersect_key($row, array_flip(['hadir', 'terlambat', 'cepat_pulang', 'sakit', 'alpa', 'menit_terlambat'])));
    }

    public function test_principal_downloads_teacher_report_as_pdf_and_excel()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        User::factory()->create()->assignRole(Role::Guru->value);
        $query = ['group' => 'guru', 'from' => '2027-01-01', 'to' => '2027-01-31'];

        $pdf = $this->actingAs($kepsek)->get(route('panel.reports.attendance', [...$query, 'format' => 'pdf']));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $this->actingAs($kepsek)->get(route('panel.reports.attendance', [...$query, 'format' => 'xlsx']))->assertOk();
        $this->actingAs($kepsek)->get(route('panel.reports.attendance', [...$query, 'to' => '2028-06-01', 'format' => 'xlsx']))->assertSessionHasErrors('to');
    }

    public function test_homeroom_teacher_only_downloads_own_class()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $wali = User::factory()->create()->assignRole(Role::Guru->value, Role::WaliKelas->value);
        $teacher = $wali->teacher()->create(['nip' => '1985']);
        $own = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $teacher->id]);
        $other = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-2', 'grade' => 10]);
        $query = ['group' => 'kelas', 'from' => '2027-01-01', 'to' => '2027-06-30', 'format' => 'xlsx'];

        $this->actingAs($wali)->get(route('panel.reports.attendance', [...$query, 'school_class_id' => $own->id]))->assertOk();
        $this->actingAs($wali)->get(route('panel.reports.attendance', [...$query, 'school_class_id' => $other->id]))->assertForbidden();
        $this->actingAs($wali)->get(route('panel.reports.attendance', ['group' => 'guru'] + $query))->assertForbidden();
    }
}
