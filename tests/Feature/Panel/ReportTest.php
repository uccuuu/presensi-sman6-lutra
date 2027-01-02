<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\CalendarEvent;
use App\Models\DailyStatus;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\AttendanceReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\SimpleExcel\SimpleExcelReader;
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

        $this->assertSame(['hari_sekolah' => 4, 'hadir' => 1, 'terlambat' => 2, 'cepat_pulang' => 1, 'sakit' => 1, 'alpa' => 0, 'menit_terlambat' => 15, 'persen_hadir' => 75.0],
            array_intersect_key($row, array_flip(['hari_sekolah', 'hadir', 'terlambat', 'cepat_pulang', 'sakit', 'alpa', 'menit_terlambat', 'persen_hadir'])));
        $this->assertArrayHasKey('dinas_luar', $row);

        // Baris jumlah menghitung ulang persentase dari jumlah hari, bukan rata-rata persentase.
        $budi = User::factory()->create(['name' => 'Pak Budi', 'username' => '1981'])->assignRole(Role::Guru->value);
        $this->day($budi, '2027-01-04', 'hadir');
        $rows = AttendanceReport::rows(collect([$guru, $budi]), Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'), 'nip');
        $total = AttendanceReport::total($rows);
        $this->assertSame(['Jumlah', 5, 80.0], [$total['nama'], $total['hari_sekolah'], $total['persen_hadir']]);
    }

    public function test_principal_downloads_teacher_report_as_excel_only()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        User::factory()->create()->assignRole(Role::Guru->value);
        $query = ['group' => 'guru', 'from' => '2027-01-01', 'to' => '2027-01-31'];

        $excel = $this->actingAs($kepsek)->get(route('panel.reports.attendance', [...$query]))->assertOk();
        $this->assertSame('no-store, private', $excel->headers->get('Cache-Control')); // rekap kehadiran tidak boleh tersimpan di cache mana pun
        $sheet = SimpleExcelReader::create($excel->baseResponse->getFile()->getPathname(), 'xlsx')->noHeaderRow()->getRows()->all();
        $this->assertStringStartsWith('REKAP', (string) $sheet[0][0]); // judul dan periode di atas tabel
        $this->assertStringStartsWith('Periode 01/01/2027 s.d. 31/01/2027', (string) $sheet[1][0]);
        $this->assertSame('% KEHADIRAN', end($sheet[2]));
        $this->assertContains('SAKIT', $sheet[2]); // label rekap KBM (S, I/D) tidak terbawa ke rekap harian
        $this->assertSame('Jumlah', end($sheet)[1]);
        $this->actingAs($kepsek)->get(route('panel.reports.attendance', [...$query, 'to' => '2028-06-01']))->assertSessionHasErrors('to');
    }

    public function test_excel_export_writes_formula_like_names_as_text()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        User::factory()->create(['name' => '=HYPERLINK("http://contoh.invalid","klik")'])->assignRole(Role::Guru->value);

        $response = $this->actingAs($kepsek)->get(route('panel.reports.attendance', ['group' => 'guru', 'from' => '2027-01-01', 'to' => '2027-01-31']));

        $zip = new \ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringNotContainsString('<f>', $sheet);
        $this->assertStringContainsString('HYPERLINK', $sheet);
    }

    public function test_homeroom_teacher_only_downloads_own_class()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $wali = User::factory()->create()->assignRole(Role::Guru->value, Role::WaliKelas->value);
        $teacher = $wali->teacher()->create(['nip' => '1985']);
        $own = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $teacher->id]);
        $other = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-2', 'grade' => 10]);
        $query = ['group' => 'kelas', 'from' => '2027-01-01', 'to' => '2027-06-30'];

        $this->actingAs($wali)->get(route('panel.reports.attendance', [...$query, 'school_class_id' => $own->id]))->assertOk();
        $this->actingAs($wali)->get(route('panel.reports.attendance', [...$query, 'school_class_id' => $other->id]))->assertForbidden();
        $this->actingAs($wali)->get(route('panel.reports.attendance', ['group' => 'guru'] + $query))->assertForbidden();
    }

    public function test_prayer_and_activity_rows()
    {
        $this->travelTo(Carbon::parse('2027-01-16 16:30'));
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $user = User::factory()->create(['username' => '0071234567'])->assignRole(Role::Siswa->value);
        $student = $user->student()->create(['nisn' => '0071234567', 'gender' => 'P', 'school_class_id' => $class->id]);
        $student->prayerAttendances()->createMany([
            ['date' => '2027-01-04', 'type' => 'dzuhur', 'status' => 'hadir'],
            ['date' => '2027-01-04', 'type' => 'ashar', 'status' => 'berhalangan'],
            ['date' => '2027-01-05', 'type' => 'dzuhur', 'status' => 'tidak_sholat'],
        ]);

        $coach = User::factory()->create()->assignRole(Role::Pembina->value);
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id]);
        $activity->members()->attach($student->id);
        $first = $activity->sessions()->create(['date' => '2027-01-09', 'starts_at' => '14:00', 'ends_at' => '16:00']);
        $activity->sessions()->create(['date' => '2027-01-16', 'starts_at' => '14:00', 'ends_at' => '16:00']);
        $first->attendances()->create(['student_id' => $student->id, 'status' => 'hadir']);

        $from = Carbon::parse('2027-01-01');
        $to = Carbon::parse('2027-01-31');
        $students = User::with('student')->whereKey($user->id)->get();

        $this->assertSame(['hadir' => 1, 'berhalangan' => 1, 'tidak_sholat' => 1, 'persen_sholat' => 50.0], array_slice(AttendanceReport::prayerRows($students, $from, $to)[0], 3));
        $this->assertSame(['sesi' => 2, 'hadir' => 1, 'izin' => 0, 'sakit' => 0, 'alpa' => 1, 'persen_hadir' => 50.0], array_slice(AttendanceReport::activityRows($activity, $students, $from, $to)[0], 3));

        // Sesi yang belum selesai dan sesi kosong di hari libur tidak dihitung alpa; siswa yang pindah dihitung sampai hari terakhirnya.
        $sessions = fn () => AttendanceReport::activityRows($activity, $students->fresh('student') ?? $students, $from, $to)[0]['sesi'];
        $activity->sessions()->create(['date' => '2027-01-23', 'starts_at' => '14:00', 'ends_at' => '16:00']);
        $this->assertSame(2, $sessions());
        $this->day($user, '2027-01-15', 'hadir');
        $student->update(['status' => 'pindah']);
        $this->assertSame(1, $sessions());
        $student->update(['status' => 'aktif']);
        CalendarEvent::create(['date' => '2027-01-16', 'type' => 'libur', 'description' => 'Libur']);
        $this->assertSame(1, $sessions());

        $query = ['group' => 'kegiatan', 'activity_id' => $activity->id, 'from' => '2027-01-01', 'to' => '2027-01-31'];
        $this->actingAs($coach)->get(route('panel.reports.attendance', $query))->assertOk();
        $other = User::factory()->create()->assignRole(Role::Pembina->value);
        $this->actingAs($other)->get(route('panel.reports.attendance', $query))->assertForbidden();
    }

    public function test_report_page_previews_rows_for_leaders_only()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        User::factory()->create(['name' => 'Rina'])->assignRole(Role::Guru->value);

        $this->actingAs($kepsek)->get(route('panel.reports.index'))
            ->assertInertia(fn ($page) => $page->component('panel/reports')
                ->where('filters.group', 'guru')
                ->where('total', 1)
                ->where('rows.0.1', 'Rina')
                ->where('headings.2', 'NIP')
                ->where('totalRow.1', 'Jumlah')
                ->where('summary.0.label', 'Tingkat kehadiran')
                ->has('summary', 3));

        $this->actingAs($kepsek)->get(route('panel.reports.index', ['group' => 'kelas']))
            ->assertInertia(fn ($page) => $page->where('title', null));

        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($guru)->get(route('panel.reports.index'))->assertForbidden();
    }

    public function test_recap_of_a_grade_or_all_classes_has_one_sheet_per_class()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'is_active' => true]);
        foreach ([['X-10', 10], ['X-2', 10], ['XI-1', 11], ['XII-1', 12]] as [$name, $grade]) {
            $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => $name, 'grade' => $grade]);
            foreach ($name === 'XII-1' ? [] : ['Andi', 'Budi'] as $student) {
                $user = User::factory()->create(['name' => "{$student} {$name}"])->assignRole(Role::Siswa->value);
                $student = $user->student()->create(['nisn' => fake()->unique()->numerify('00########'), 'gender' => 'L', 'school_class_id' => $class->id]);
                $this->day($user, '2027-01-04', $name === 'X-2' ? 'alpa' : 'hadir');
                $student->prayerAttendances()->create(['date' => '2027-01-04', 'type' => 'dzuhur', 'status' => 'hadir']);
            }
        }
        $query = fn (array $more) => ['group' => 'kelas', 'from' => '2027-01-01', 'to' => '2027-01-31', ...$more];
        $sheets = function (array $more) use ($kepsek, $query) {
            $file = $this->actingAs($kepsek)->get(route('panel.reports.attendance', $query($more)))->assertOk()->baseResponse->getFile()->getPathname();
            $reader = new Reader;
            $reader->open($file);
            $names = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $rows = array_map(fn ($row) => $row->toArray(), iterator_to_array($sheet->getRowIterator()));
                $names[$sheet->getName()] = array_column(array_slice($rows, 3, 2), 1);
            }
            $reader->close();

            return $names;
        };

        // Urut X-2 lalu X-10; kelas tanpa siswa dilewati.
        $this->assertSame(['X-2' => ['Andi X-2', 'Budi X-2'], 'X-10' => ['Andi X-10', 'Budi X-10'], 'XI-1' => ['Andi XI-1', 'Budi XI-1']], $sheets(['scope' => 'semua']));
        $this->assertSame(['X-2', 'X-10'], array_keys($sheets(['scope' => 'jenjang-10', 'group' => 'sholat'])));
        $this->actingAs($kepsek)->get(route('panel.reports.attendance', $query(['scope' => 'jenjang-12'])))->assertRedirect();
        $this->actingAs($kepsek)->get(route('panel.reports.attendance', $query([])))->assertSessionHasErrors('scope');
        $this->actingAs($kepsek)->get(route('panel.reports.attendance', $query(['scope' => 'jenjang-9'])))->assertSessionHasErrors('scope');

        $this->actingAs($kepsek)->get(route('panel.reports.index', $query(['scope' => 'semua'])))->assertInertia(fn ($page) => $page
            ->where('title', 'Rekap Presensi Siswa Semua Kelas')->where('headings.1', 'Kelas')->has('rows', 3)->where('people', 6)
            ->where('rows.0.1', 'X-2')->where('rows.0.2', 2)->where('totalRow.2', 6)->where('summary.0.value', '66,7%'));

        $wali = User::factory()->create()->assignRole(Role::WaliKelas->value);
        $wali->teacher()->create(['nip' => '1986'])->homeroomClasses()->save(SchoolClass::where('name', 'X-2')->firstOrFail());
        $this->actingAs($wali)->get(route('panel.reports.attendance', $query(['scope' => 'semua'])))->assertForbidden();
    }

    public function test_people_who_left_stay_in_the_recap_of_the_period_they_attended()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $moved = User::factory()->create(['name' => 'Siswa pindah', 'is_active' => false])->assignRole(Role::Siswa->value);
        $moved->student()->create(['nisn' => '0071234567', 'gender' => 'P', 'school_class_id' => $class->id, 'status' => 'pindah']);
        $retired = User::factory()->create(['name' => 'Guru pensiun', 'is_active' => false])->assignRole(Role::Guru->value);
        foreach ([$moved, $retired] as $user) {
            $this->day($user, '2026-12-14', 'hadir');
        }
        $names = fn (array $query) => $this->actingAs($kepsek)->get(route('panel.reports.index', $query))->assertOk()->viewData('page')['props']['rows'];

        foreach ([['group' => 'guru'], ['group' => 'kelas', 'school_class_id' => $class->id]] as $query) {
            $this->assertCount(1, $names([...$query, 'from' => '2026-12-01', 'to' => '2026-12-31']));
            $this->assertCount(0, $names([...$query, 'from' => '2027-01-01', 'to' => '2027-01-31']));
        }
    }
}
