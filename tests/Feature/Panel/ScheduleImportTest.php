<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\PastSchedule;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ScheduleSheet;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Tests\TestCase;

class ScheduleImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
        $this->year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
    }

    private function teacher(string $name, ?int $code = null): Teacher
    {
        $user = User::factory()->create(['name' => $name])->assignRole(Role::Guru->value);

        return $user->teacher()->create(['nip' => fake()->unique()->numerify('19##########'), 'code' => $code]);
    }

    private function class(string $name, int $grade): SchoolClass
    {
        return SchoolClass::create(['academic_year_id' => $this->year->id, 'name' => $name, 'grade' => $grade]);
    }

    /** @param  array<string, mixed>  $data  isi berkas Waka (classes, teachers, grid, times) */
    private function file(array $data): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'jadwal').'.xlsx';
        ScheduleSheet::write($path, $data + ['year' => '2026/2027']);

        return new UploadedFile($path, 'jadwal.xlsx', null, null, true);
    }

    private function import(UploadedFile $file, ?string $from = null): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('panel.schedules.import'), ['file' => $file, 'starts_on' => $from]);
    }

    public function test_waka_file_sets_codes_classes_homerooms_schedule_and_times()
    {
        $kimia = Subject::create(['name' => 'Kimia']);
        $arham = $this->teacher('Arham Benyamin Amali, S.Pd.', 1);
        $astri = $this->teacher('Astriawati, S.Pd.'); // belum punya kode: diisi dari nama
        $xi = $this->class('XI-1', 11);
        $old = Schedule::create(['school_class_id' => $xi->id, 'teacher_id' => $arham->id, 'subject_id' => $kimia->id, 'day' => 3, 'period' => 1]);
        $kept = Schedule::create(['school_class_id' => $this->class('XII-1', 12)->id, 'teacher_id' => $arham->id, 'subject_id' => $kimia->id, 'day' => 3, 'period' => 1]);

        $this->import($this->file([
            'classes' => [10 => ['X-1'], 11 => ['XI-1']],
            'teachers' => [
                ['code' => 1, 'name' => 'ARHAM BENYAMIN AMALI, S.Pd', 'subjects' => [11 => 'KIMIA', 12 => 'KIMIA'], 'hours' => ['XI-1' => 1]],
                ['code' => 28, 'name' => 'ASTRIAWATI, S.Pd', 'subjects' => [10 => 'EKONOMI', 11 => '"PRAKARYA;EKONOMI"'], 'hours' => ['X-1' => 1, 'XI-1' => 1], 'homeroom' => 'X-1'],
            ],
            'grid' => [1 => [2 => ['XI-1' => 1, 'X-1' => '28 EKO'], 3 => ['XI-1' => 28]], 5 => [2 => ['X-1' => 28]]],
            'times' => [
                1 => [2 => ['08.00', '08.45'], 3 => ['8.45', '09.30'], 9 => ['12.45', '13.30']],
                2 => [2 => ['08.10', '08.50']], // Selasa s/d Kamis; juga dipakai Jumat yang tidak punya jam ke-2
                5 => [9 => ['13.00', '13.45']],
            ],
        ]))->assertSessionHasNoErrors();

        $x = SchoolClass::where('name', 'X-1')->firstOrFail(); // kelas baru dari DESIGN
        $this->assertSame([$this->year->id, 10, $astri->id], [$x->academic_year_id, $x->grade, $x->homeroom_teacher_id]);
        $this->assertTrue($astri->user?->hasRole(Role::WaliKelas->value));
        $this->assertSame(28, $astri->fresh()?->code);
        $this->assertModelMissing($old);
        $this->assertModelExists($kept);
        $this->assertSame(1, Subject::whereRaw('lower(name) = ?', ['kimia'])->count());
        $this->assertDatabaseHas('schedules', ['school_class_id' => $xi->id, 'day' => 1, 'period' => 2, 'teacher_id' => $arham->id, 'subject_id' => $kimia->id, 'starts_at' => '08:00:00', 'ends_at' => '08:45:00']);
        $this->assertDatabaseHas('schedules', ['school_class_id' => $xi->id, 'day' => 1, 'period' => 3, 'teacher_id' => $astri->id, 'subject_id' => Subject::where('name', 'Prakarya / Ekonomi')->value('id'), 'starts_at' => '08:45:00']);
        $this->assertDatabaseHas('schedules', ['school_class_id' => $x->id, 'day' => 5, 'period' => 2, 'subject_id' => Subject::where('name', 'Ekonomi')->value('id'), 'starts_at' => '08:10:00']);
        Storage::disk('local')->assertExists(ScheduleSheet::STORED);
        $this->assertSame(5, Schedule::count()); // 4 baru + jadwal XII-1 yang tidak ada di berkas
    }

    public function test_new_semester_keeps_the_old_lessons_and_unchanged_ones()
    {
        $this->travelTo('2027-02-02 08:00');
        $this->teacher('Rina', 1);
        $this->teacher('Budi', 2);
        $this->class('X-1', 10);
        $teachers = [['code' => 1, 'name' => 'Rina', 'subjects' => [10 => 'KIMIA']], ['code' => 2, 'name' => 'Budi', 'subjects' => [10 => 'FISIKA']]];
        $file = fn (array $grid) => $this->file(['classes' => [10 => ['X-1']], 'teachers' => $teachers, 'grid' => [1 => $grid], 'times' => [1 => [1 => ['07.30', '08.10'], 2 => ['08.10', '08.50'], 3 => ['08.50', '09.30']]]]);
        $this->import($file([1 => ['X-1' => 1], 2 => ['X-1' => 1], 3 => ['X-1' => 2]]), '2026-07-13')->assertSessionHasNoErrors();
        $kept = Schedule::where('period', 1)->firstOrFail();

        // Semester baru mulai 1 Februari: jam ke-2 pindah ke Budi, jam ke-3 dihapus. Diunggah dua kali, hasilnya sama.
        foreach ([1, 2] as $_) {
            $this->import($file([1 => ['X-1' => 1], 2 => ['X-1' => 2]]), '2027-02-01')->assertSessionHasNoErrors();
        }
        $this->assertSame('2026-07-13', $kept->fresh()?->starts_on?->toDateString());
        $this->assertSame('2027-02-01', Schedule::where('period', 2)->firstOrFail()->starts_on?->toDateString());
        $this->assertSame([[2, '2026-07-13', '2027-01-31'], [3, '2026-07-13', '2027-01-31']], PastSchedule::orderBy('period')->get()
            ->map(fn (PastSchedule $row) => [$row->period, $row->starts_on?->toDateString(), $row->ended_on->toDateString()])->all());
    }

    public function test_recap_print_follows_the_schedule_of_that_time()
    {
        $disk = Storage::disk('local');
        $disk->put(ScheduleSheet::RECAP, 'ganjil');
        ScheduleSheet::retireRecap(Carbon::parse('2027-02-01'));
        $disk->put(ScheduleSheet::RECAP, 'genap');
        ScheduleSheet::retireRecap(Carbon::parse('2027-02-01')); // berkas genap diunggah ulang
        $read = fn (string $date) => $disk->get(ScheduleSheet::recapFor(Carbon::parse($date)));
        $this->assertSame(['ganjil', 'ganjil', 'genap'], [$read('2026-12-31'), $read('2027-01-31'), $read('2027-02-01')]);
        ScheduleSheet::retireRecap(Carbon::parse('2027-01-11')); // tanggal berlakunya dimajukan
        $this->assertSame(['ganjil', 'genap'], [$read('2027-01-10'), $read('2027-01-11')]);
    }

    public function test_one_wrong_entry_cancels_the_whole_import()
    {
        $this->teacher('Rina', 5);
        $this->class('X-1', 10);
        $this->class('XI-1', 11);
        Schedule::create(['school_class_id' => SchoolClass::firstOrFail()->id, 'teacher_id' => Teacher::firstOrFail()->id, 'subject_id' => Subject::create(['name' => 'Biologi'])->id, 'day' => 1, 'period' => 1]);

        $this->import($this->file([
            'classes' => [10 => ['X-1', 'X-9'], 11 => ['XI-1']],
            'teachers' => [
                ['code' => 5, 'name' => 'Rina', 'subjects' => [10 => 'BIOLOGI', 12 => 'FISIKA']],
                ['code' => 9, 'name' => 'Pak Tono', 'subjects' => [10 => 'KIMIA']],
            ],
            'grid' => [1 => [2 => ['X-1' => 5, 'XI-1' => 5, 'X-9' => 5], 3 => ['X-1' => 77, 'XI-1' => 'Pak Budi'], 4 => ['X-1' => 9]]],
            'times' => [1 => [1 => ['08.00', '07.15']]],
        ]))->assertSessionHasErrors('file');

        $errors = (string) session('errors')?->first('file');
        $this->assertStringContainsString('Kelas X-9 ada di SUSUN', $errors);
        $this->assertStringContainsString('Senin jam ke-2 kelas XI-1: kode 5 tidak punya mapel kelas XI', $errors);
        $this->assertStringContainsString('kode 77 tidak ada di DESIGN', $errors);
        $this->assertStringContainsString('"Pak Budi" bukan kode guru', $errors);
        $this->assertStringContainsString('Guru kode 9 (Pak Tono) belum ada di Data guru', $errors);
        $this->assertStringContainsString('Jam masuk Senin jam ke-1:', $errors);
        $this->assertSame(1, Schedule::count());
        $this->assertSame(2, SchoolClass::count());
        Storage::disk('local')->assertMissing(ScheduleSheet::STORED);
    }

    public function test_missing_grade_subject_uses_the_teachers_only_subject_with_a_warning()
    {
        $this->teacher('Muh. Angga Wasita, S.Pd.', 12);
        $this->class('XII-3', 12);

        $this->import($this->file([
            'classes' => [12 => ['XII-3']],
            'teachers' => [['code' => 12, 'name' => 'MUH. ANGGA WASITA, S.Pd', 'subjects' => [10 => 'KIMIA', 11 => 'KIMIA'], 'hours' => ['XII-3' => 1]]],
            'grid' => [2 => [1 => ['XII-3' => 12]]],
        ]))->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', 'Jadwal diimpor: 1 jam pelajaran untuk 1 kelas. Perlu dicek: kode 12 belum punya mapel kelas XII di DESIGN, dipakai Kimia.');

        $this->assertDatabaseHas('schedules', ['day' => 2, 'period' => 1, 'subject_id' => Subject::where('name', 'Kimia')->value('id'), 'starts_at' => null]);
    }

    public function test_download_is_the_current_schedule_in_waka_format_and_can_be_uploaded_again()
    {
        $teacher = $this->teacher('Rina Sari, S.Pd.', 5);
        $class = $this->class('X-1', 10);
        $class->update(['homeroom_teacher_id' => $teacher->id]);
        $subject = Subject::create(['name' => 'Prakarya / Ekonomi']);
        Schedule::create(['school_class_id' => $class->id, 'teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'day' => 5, 'period' => 2, 'starts_at' => '08:00', 'ends_at' => '08:45']);

        $response = $this->actingAs($this->admin)->get(route('panel.schedules.template'))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();

        $reader = new Reader;
        $reader->open($path);
        $names = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $names[] = $sheet->getName();
        }
        $reader->close();
        $this->assertSame(['DESIGN', 'SUSUN', 'JAM MASUK', 'PETUNJUK'], $names);

        $sheet = ScheduleSheet::read($path);
        $this->assertSame([], $sheet['errors']);
        $this->assertSame(['name' => 'Rina Sari, S.Pd.', 'subjects' => [10 => 'Prakarya;Ekonomi', 11 => '', 12 => ''], 'homeroom' => 'X-1', 'row' => 6], $sheet['teachers'][5]);
        $this->assertSame([['day' => 5, 'period' => 2, 'class' => 'X-1', 'code' => 5, 'at' => 'Jumat jam ke-2 kelas X-1']], $sheet['cells']);
        $this->assertSame(['08:00:00', '08:45:00'], ScheduleSheet::timesFor($sheet['times'], 5, 2));
        $this->assertNull(ScheduleSheet::timesFor($sheet['times'], 1, 2)); // Senin tidak punya jadwal ber-jam di jam itu

        $this->import(new UploadedFile($path, 'jadwal.xlsx', null, null, true))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('schedules', ['school_class_id' => $class->id, 'day' => 5, 'period' => 2, 'subject_id' => $subject->id]);

        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($guru)->get(route('panel.schedules.template'))->assertForbidden();
        $this->actingAs($guru)->post(route('panel.schedules.import'))->assertForbidden();
    }

    public function test_two_table_waka_bell_sheet_and_separate_monday_table_are_both_read()
    {
        $path = tempnam(sys_get_temp_dir(), 'jam').'.xlsx';
        SimpleExcelWriter::create($path)->noHeaderRow()->addRows([
            ['JAM MASUK SENIN S/D KAMIS', '', '', '', '', "JAM MASUK JUM'AT"],
            [],
            [1, '07.15', '08.00', '', '', 1, '07.30', '08.10'],
            [2, '08.00', '08.45', '', '', 2, '08.10', '08.50'],
        ])->close();
        $old = ScheduleSheet::read($path)['times'];
        $this->assertSame(['07:15:00', '08:00:00'], ScheduleSheet::timesFor($old, 3, 1));
        $this->assertSame(['07:30:00', '08:10:00'], ScheduleSheet::timesFor($old, 5, 1));
        $this->assertSame(['08:00:00', '08:45:00'], ScheduleSheet::timesFor($old, 6, 2)); // Sabtu memakai jam Kamis

        SimpleExcelWriter::create($path)->noHeaderRow()->addRows([
            ['JAM MASUK SENIN', '', '', '', '', 'JAM MASUK SELASA S/D KAMIS'],
            [1, '07.15', '08.10', '', '', 1, '07.30', '08.10'],
        ])->close();
        $new = ScheduleSheet::read($path)['times'];
        $this->assertSame(['07:15:00', '08:10:00'], ScheduleSheet::timesFor($new, 1, 1));
        $this->assertSame(['07:30:00', '08:10:00'], ScheduleSheet::timesFor($new, 2, 1));
    }

    public function test_manual_schedule_time_is_optional()
    {
        $teacher = $this->teacher('Rina');
        $subject = Subject::create(['name' => 'Biologi']);
        $class = $this->class('X-1', 10);
        $slot = ['teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'day' => 1, 'period' => 1];

        $this->actingAs($this->admin)->post(route('panel.schedules.store', $class), $slot)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.schedules.store', $class), [...$slot, 'period' => 2, 'starts_at' => '07:30'])
            ->assertSessionHasErrors('ends_at');
    }
}
