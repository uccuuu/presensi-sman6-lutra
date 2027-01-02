<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\DailyStatus;
use App\Models\Journal;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ScheduleSheet;
use App\Support\TeachingReport;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

class TeachingReportTest extends TestCase
{
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $this->subject = Subject::create(['name' => 'Kimia']);
        // Senin 4 s.d. Sabtu 9 Januari 2027; Rabu libur.
        CalendarEvent::create(['date' => '2027-01-06', 'type' => 'libur', 'description' => 'Libur']);
        $this->travelTo(Carbon::parse('2027-01-09 18:00'));
    }

    private function teacher(string $name, int $code): Teacher
    {
        $user = User::factory()->create(['name' => $name])->assignRole(Role::Guru->value);

        return $user->teacher()->create(['nip' => fake()->unique()->numerify('19##########'), 'code' => $code]);
    }

    private function lesson(Teacher $teacher, int $day, int $period, ?string $starts = null, ?string $ends = null): void
    {
        Schedule::create(['school_class_id' => $this->class->id, 'teacher_id' => $teacher->id, 'subject_id' => $this->subject->id,
            'day' => $day, 'period' => $period, 'starts_at' => $starts, 'ends_at' => $ends]);
    }

    private function journal(Teacher $teacher, string $date, int $period): void
    {
        Journal::forceCreate(['teacher_id' => $teacher->id, 'school_class_id' => $this->class->id, 'subject_id' => $this->subject->id,
            'date' => $date, 'period' => $period, 'material' => 'Ikatan kimia']);
    }

    private function check(Teacher $teacher, string $type, string $at): void
    {
        Attendance::forceCreate(['user_id' => $teacher->user_id, 'date' => substr($at, 0, 10), 'type' => $type, 'recorded_at' => $at,
            'lat' => -2.5, 'lng' => 120.3, 'accuracy_m' => 10, 'distance_to_edge_m' => -5]);
    }

    /** @return array{Teacher, Teacher} */
    private function week(): array
    {
        $rina = $this->teacher('Bu Rina', 1);
        $this->lesson($rina, 1, 2, '08:10', '08:50');
        $this->lesson($rina, 2, 3, '08:50', '09:30');
        $this->lesson($rina, 3, 1, '07:30', '08:10'); // Rabu libur, tidak dihitung
        $this->lesson($rina, 4, 2);                   // tanpa jam
        $this->lesson($rina, 5, 2, '08:10', '08:50');
        $this->journal($rina, '2027-01-04', 2);
        $this->check($rina, 'masuk', '2027-01-04 07:20:00');
        $this->journal($rina, '2027-01-05', 3);
        $this->check($rina, 'masuk', '2027-01-05 09:00:00'); // masuk sesudah jam pelajaran mulai: T
        DailyStatus::create(['user_id' => $rina->user_id, 'date' => '2027-01-07', 'status' => 'sakit']);

        $budi = $this->teacher('Pak Budi', 2);
        $this->lesson($budi, 1, 4, '09:30', '10:10');
        $this->lesson($budi, 6, 4, '09:30', '10:10');
        $this->journal($budi, '2027-01-09', 4);
        $this->check($budi, 'pulang', '2027-01-09 09:45:00'); // pulang sebelum jam pelajaran selesai: T
        DailyStatus::create(['user_id' => $budi->user_id, 'date' => '2027-01-04', 'status' => 'dinas_luar']);

        return [$rina, $budi];
    }

    public function test_lessons_are_counted_from_journals_statuses_and_check_times()
    {
        [$rina, $budi] = $this->week();
        $counts = TeachingReport::counts(Teacher::with('user')->get(), Carbon::parse('2027-01-04'), Carbon::parse('2027-01-31'));

        $this->assertSame(['jam_kbm' => 4, 'terlambat' => 1, 'sakit' => 1, 'izin_dinas' => 0, 'alpa' => 1], $counts[$rina->id]);
        $this->assertSame(['jam_kbm' => 2, 'terlambat' => 1, 'sakit' => 0, 'izin_dinas' => 1, 'alpa' => 0], $counts[$budi->id]);
        $this->assertSame(1, TeachingReport::weeks(Carbon::parse('2027-01-04'), Carbon::parse('2027-01-31')));

        // Hari ini: jam pelajaran yang belum selesai belum dihitung.
        $this->travelTo(Carbon::parse('2027-01-09 10:00'));
        $this->assertSame(1, TeachingReport::counts(Teacher::with('user')->get(), Carbon::parse('2027-01-04'), Carbon::parse('2027-01-09'))[$budi->id]['jam_kbm']);
    }

    public function test_principal_sees_the_recap_on_screen()
    {
        $this->week();
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);

        $this->actingAs($kepsek)->get(route('panel.reports.index', ['group' => 'kbm', 'from' => '2027-01-04', 'to' => '2027-01-31']))
            ->assertInertia(fn ($page) => $page
                ->where('headings', ['No', 'Nama', 'Kode', 'Jam KBM', 'T', 'S', 'I/D', 'A', 'Jumlah S+I+A', '% Kehadiran'])
                ->where('rows.0', [1, 'Bu Rina', '1', 4, 1, 1, 0, 1, 2, 50])
                ->where('totalRow', ['', 'Jumlah', '', 6, 2, 1, 1, 1, 3, 50])
                ->where('recapTemplate', false));

        $guru = User::role(Role::Guru->value)->first();
        $this->actingAs($guru)->get(route('panel.reports.attendance', ['group' => 'kbm', 'from' => '2027-01-04', 'to' => '2027-01-31']))->assertForbidden();
    }

    public function test_download_fills_the_r_hd_sheet_of_the_schools_own_file()
    {
        [$rina, $budi] = $this->week();
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $query = ['group' => 'kbm', 'from' => '2027-01-04', 'to' => '2027-01-31'];

        $this->actingAs($kepsek)->get(route('panel.reports.attendance', $query))->assertRedirect();
        $this->assertSame('error', session('inertia.flash_data')['toast']['type'] ?? null);

        // File Waka dengan sheet R-HD masuk lewat impor jadwal; cetakannya disimpan.
        $path = $this->wakaFile();
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $this->actingAs($admin)->post(route('panel.schedules.import'), ['file' => new UploadedFile($path, 'jadwal.xlsx', null, null, true)])->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists(ScheduleSheet::RECAP);

        $excel = $this->actingAs($kepsek)->get(route('panel.reports.attendance', $query))->assertOk();
        $file = $excel->baseResponse->getFile()->getPathname();
        $rows = ScheduleSheet::read($file)['teachers'];
        $cells = $this->sheet($file, 'R-HD');
        $this->assertSame([1, 'Januari', 'Januari', 2027], [$cells['I2'], $cells['H3'], $cells['M3'], $cells['R3']]);
        $line = $rows[1]['row'] + 1;
        $this->assertSame([1, 1, 0, 1], [$cells["J{$line}"], $cells["K{$line}"], $cells["L{$line}"], $cells["M{$line}"]]);
        $line = $rows[2]['row'] + 1;
        $this->assertSame([1, 0, 1, 0], [$cells["J{$line}"], $cells["K{$line}"], $cells["L{$line}"], $cells["M{$line}"]]);
        $this->assertSame('=IFERROR(J7/$I7,"")', $cells['O7']); // rumus sekolah tetap

        $zip = new ZipArchive;
        $zip->open($file);
        $this->assertStringContainsString('fullCalcOnLoad="1"', (string) $zip->getFromName('xl/workbook.xml'));
        $zip->close();
    }

    public function test_changing_the_schedule_does_not_change_earlier_recaps()
    {
        [$rina, $budi] = $this->week();
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $counts = fn (string $from, string $to) => TeachingReport::counts(Teacher::with('user')->get(), Carbon::parse($from), Carbon::parse($to));
        $before = $counts('2027-01-04', '2027-01-09');
        $monday = Schedule::where('teacher_id', $rina->id)->where('day', 1)->firstOrFail();
        $change = fn (array $data) => $this->actingAs($admin)->put(route('panel.schedules.update', $monday), ['teacher_id' => $budi->id, 'subject_id' => $this->subject->id,
            'day' => 1, 'period' => 2, 'starts_at' => '08:10', 'ends_at' => '08:50', ...$data]);

        $change(['starts_on' => '2026-07-01'])->assertSessionHasErrors('starts_on'); // sebelum tahun ajaran
        $change(['starts_on' => '2027-03-01'])->assertSessionHasErrors('starts_on');

        // Mulai Senin 11 Januari jam ke-2 dipegang Pak Budi, dan jam Selasa dihapus.
        $change(['starts_on' => '2027-01-11'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->delete(route('panel.schedules.destroy', Schedule::where('teacher_id', $rina->id)->where('day', 2)->firstOrFail()), ['starts_on' => '2027-01-11'])->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2027-01-12 18:00'));
        $this->assertSame($before, $counts('2027-01-04', '2027-01-09'), 'minggu lama tidak berubah');
        $this->assertSame([0, 2], [$counts('2027-01-11', '2027-01-12')[$rina->id]['jam_kbm'], $counts('2027-01-11', '2027-01-12')[$budi->id]['jam_kbm']]);

        // Ternyata salah isi sejak awal: berlaku mulai 4 Januari, jadi minggu lama ikut dibetulkan tanpa terhitung dobel.
        $change(['starts_on' => '2027-01-04'])->assertSessionHasNoErrors();
        $fixed = $counts('2027-01-04', '2027-01-09');
        $this->assertSame([$before[$rina->id]['jam_kbm'] - 1, $before[$budi->id]['jam_kbm'] + 1], [$fixed[$rina->id]['jam_kbm'], $fixed[$budi->id]['jam_kbm']]);
    }

    public function test_recaps_of_a_finished_year_and_of_retired_teachers_stay()
    {
        [$rina, $budi] = $this->week();
        $counts = fn () => TeachingReport::counts(Teacher::with('user')->get(), Carbon::parse('2027-01-04'), Carbon::parse('2027-01-09'));
        $before = $counts();
        AcademicYear::create(['name' => '2027/2028', 'starts_on' => '2027-07-12', 'ends_on' => '2028-06-30'])->activate();
        $this->travelTo(Carbon::parse('2027-08-31'));
        $this->assertSame($before, $counts());
        $this->assertSame(0, TeachingReport::counts(Teacher::with('user')->get(), Carbon::parse('2027-08-01'), Carbon::parse('2027-08-31'))[$rina->id]['jam_kbm'], 'jadwal tahun lalu tidak ditagih lagi');

        $budi->user?->forceFill(['is_active' => false])->save();
        $names = fn (string $from, string $to) => array_column(TeachingReport::rows(Teacher::with('user', 'schedules')->get(), Carbon::parse($from), Carbon::parse($to)), 'nama');
        $this->assertContains('Pak Budi', $names('2027-01-04', '2027-01-09'));
        $this->assertNotContains('Pak Budi', $names('2027-08-01', '2027-08-31'));
    }

    /** File Waka buatan aplikasi ditambah sheet R-HD seperti milik sekolah (isi palsu, tanpa data asli). */
    private function wakaFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'waka').'.xlsx';
        ScheduleSheet::write($path, ['year' => '2026/2027', 'classes' => [10 => ['X-1']],
            'teachers' => [['code' => 1, 'name' => 'Bu Rina', 'subjects' => [10 => 'KIMIA']], ['code' => 2, 'name' => 'Pak Budi', 'subjects' => [10 => 'KIMIA']]],
            'grid' => [1 => [2 => ['X-1' => 1], 4 => ['X-1' => 2]], 2 => [3 => ['X-1' => 1]], 3 => [1 => ['X-1' => 1]], 4 => [2 => ['X-1' => 1]], 5 => [2 => ['X-1' => 1]], 6 => [4 => ['X-1' => 2]]],
            'times' => [1 => [2 => ['08.10', '08.50'], 4 => ['09.30', '10.10']], 2 => [2 => ['08.10', '08.50'], 3 => ['08.50', '09.30'], 4 => ['09.30', '10.10']], 5 => [2 => ['08.10', '08.50']]]]);

        $zip = new ZipArchive;
        $zip->open($path);
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $zip->addFromString('xl/worksheets/rhd.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="'.$ns.'"><sheetData>'
            .'<row r="2"><c r="H2" t="inlineStr"><is><t>MASA KBM:</t></is></c><c r="I2"><v>8</v></c></row>'
            .'<row r="3"><c r="H3" t="inlineStr"><is><t>Juli</t></is></c><c r="M3" t="inlineStr"><is><t>Juli</t></is></c><c r="R3"><v>2024</v></c></row>'
            .'<row r="7"><c r="G7"><f>DESIGN!C6</f></c><c r="O7"><f>IFERROR(J7/$I7,"")</f></c></row>'
            .'</sheetData></worksheet>');
        $zip->addFromString('xl/workbook.xml', str_replace('</sheets>', '<sheet name="R-HD" sheetId="99" r:id="rIdRhd"/></sheets>', (string) $zip->getFromName('xl/workbook.xml')));
        $zip->addFromString('xl/_rels/workbook.xml.rels', str_replace('</Relationships>', '<Relationship Id="rIdRhd" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/rhd.xml"/></Relationships>', (string) $zip->getFromName('xl/_rels/workbook.xml.rels')));
        $zip->addFromString('[Content_Types].xml', str_replace('</Types>', '<Override PartName="/xl/worksheets/rhd.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>', (string) $zip->getFromName('[Content_Types].xml')));
        $zip->close();

        return $path;
    }

    /** @return array<string, mixed> alamat sel => isi (rumus ditulis dengan "=") */
    private function sheet(string $path, string $name): array
    {
        $reader = new Reader(new ReaderOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));
        $reader->open($path);
        $cells = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() !== $name) {
                continue;
            }
            foreach ($sheet->getRowIterator() as $number => $row) {
                foreach ($row->cells as $index => $cell) {
                    $letters = '';
                    for ($i = $index + 1; $i > 0; $i = intdiv($i - 1, 26)) {
                        $letters = chr(65 + ($i - 1) % 26).$letters;
                    }
                    $cells[$letters.$number] = $cell->getValue();
                }
            }
        }
        $reader->close();

        return $cells;
    }
}
