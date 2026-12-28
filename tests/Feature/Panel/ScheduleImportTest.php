<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ScheduleSheet;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ScheduleImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var array<string, SchoolClass> */
    private array $classes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        foreach (['X-1' => 10, 'XI-1' => 11, 'XII-1' => 12] as $name => $grade) {
            $this->classes[$name] = SchoolClass::create(['academic_year_id' => $year->id, 'name' => $name, 'grade' => $grade]);
        }
    }

    private function teacher(string $name, ?int $code = null): Teacher
    {
        $user = User::factory()->create(['name' => $name])->assignRole(Role::Guru->value);

        return $user->teacher()->create(['nip' => fake()->unique()->numerify('19##########'), 'code' => $code]);
    }

    /**
     * @param  list<string>  $classes
     * @param  list<array{code: int, name: string, subjects?: array<int, string>}>  $teachers
     * @param  array<int, array<int, array<string, int|string>>>  $grid
     * @param  array<int, array{0: string, 1: string, 2?: string, 3?: string, 4?: string}>  $times
     */
    private function file(array $classes, array $teachers, array $grid, array $times = []): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'jadwal').'.xlsx';
        ScheduleSheet::write($path, $classes, $teachers, $grid, 'JADWAL PELAJARAN', $times); // dengan baris judul seperti berkas sekolah

        return new UploadedFile($path, 'jadwal.xlsx', null, null, true);
    }

    public function test_school_grid_replaces_schedules_of_the_classes_in_the_file()
    {
        $kimia = Subject::create(['name' => 'Kimia']);
        $arham = $this->teacher('Arham Benyamin Amali, S.Pd.', 1);
        $astri = $this->teacher('Astriawati, S.Pd.'); // belum punya kode: diisi dari nama
        $old = Schedule::create(['school_class_id' => $this->classes['XI-1']->id, 'teacher_id' => $arham->id, 'subject_id' => $kimia->id, 'day' => 3, 'period' => 1, 'starts_at' => '07:30', 'ends_at' => '08:15']);
        $kept = Schedule::create(['school_class_id' => $this->classes['XII-1']->id, 'teacher_id' => $arham->id, 'subject_id' => $kimia->id, 'day' => 3, 'period' => 1, 'starts_at' => '07:30', 'ends_at' => '08:15']);

        $this->actingAs($this->admin)->post(route('panel.schedules.import'), ['file' => $this->file(['X-1', 'X-6', 'XI-1'], [
            ['code' => 1, 'name' => 'ARHAM BENYAMIN AMALI, S.Pd', 'subjects' => [11 => 'KIMIA', 12 => 'KIMIA']],
            ['code' => 28, 'name' => 'ASTRIAWATI, S.Pd', 'subjects' => [10 => 'Ekonomi', 11 => 'Prakarya;Ekonomi']],
        ], [
            1 => [2 => ['XI-1' => 1, 'X-1' => '28 EKO'], 3 => ['XI-1' => 28]],
        ])])->assertSessionHasNoErrors();

        $this->assertModelMissing($old);
        $this->assertModelExists($kept);
        $this->assertSame(28, $astri->fresh()?->code);
        $this->assertSame(3, Schedule::whereIn('school_class_id', [$this->classes['X-1']->id, $this->classes['XI-1']->id])->count());
        $this->assertSame(1, Subject::whereRaw('lower(name) = ?', ['kimia'])->count());
        $this->assertDatabaseHas('schedules', ['school_class_id' => $this->classes['XI-1']->id, 'day' => 1, 'period' => 2, 'teacher_id' => $arham->id, 'subject_id' => $kimia->id, 'starts_at' => null]);
        $combined = Subject::where('name', 'Prakarya / Ekonomi')->firstOrFail();
        $this->assertDatabaseHas('schedules', ['school_class_id' => $this->classes['XI-1']->id, 'day' => 1, 'period' => 3, 'teacher_id' => $astri->id, 'subject_id' => $combined->id]);
        $this->assertDatabaseHas('schedules', ['school_class_id' => $this->classes['X-1']->id, 'subject_id' => Subject::where('name', 'Ekonomi')->value('id')]);

        $this->actingAs($this->admin)->get(route('panel.schedules.index', ['kelas' => $this->classes['XI-1']->id]))
            ->assertInertia(fn ($page) => $page->where('schedules.0.starts_at', null)->where('schedules.0.period', 2));
    }

    public function test_one_wrong_cell_cancels_the_whole_import()
    {
        $this->teacher('Rina', 5);
        Schedule::create(['school_class_id' => $this->classes['X-1']->id, 'teacher_id' => Teacher::firstOrFail()->id, 'subject_id' => Subject::create(['name' => 'Biologi'])->id, 'day' => 1, 'period' => 1]);

        $this->actingAs($this->admin)->post(route('panel.schedules.import'), ['file' => $this->file(['X-1', 'XI-1', 'X-9'], [
            ['code' => 5, 'name' => 'Rina', 'subjects' => [10 => 'Biologi']],
        ], [
            1 => [2 => ['X-1' => 5, 'XI-1' => 5, 'X-9' => 5], 3 => ['X-1' => 77, 'XI-1' => 'Pak Budi']],
        ])])->assertSessionHasErrors('file');

        $errors = (string) session('errors')?->first('file');
        $this->assertStringContainsString('Kelas X-9 tidak ada', $errors);
        $this->assertStringContainsString('Senin jam ke-2 kelas XI-1: kode 5 tidak punya mapel kelas XI', $errors);
        $this->assertStringContainsString('kode 77 belum dimiliki guru', $errors);
        $this->assertStringContainsString('"Pak Budi" bukan kode guru', $errors);
        $this->assertSame(1, Schedule::count());
    }

    public function test_template_follows_the_school_grid_and_needs_school_access()
    {
        $this->teacher('Rina', 5);
        $response = $this->actingAs($this->admin)->get(route('panel.schedules.template'))->assertOk();

        $reader = new Reader;
        $reader->open($response->baseResponse->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        $this->assertSame(['Pembagian tugas', 'Jam pelajaran', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Petunjuk'], array_keys($sheets));
        $this->assertSame([5, 'Rina', '', '', ''], $sheets['Pembagian tugas'][1]);
        $this->assertSame(['Jam ke', 'X-1', 'XI-1', 'XII-1'], $sheets['Senin'][0]);
        $this->assertCount(ScheduleSheet::PERIODS + 1, $sheets['Senin']);

        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($guru)->get(route('panel.schedules.template'))->assertForbidden();
        $this->actingAs($guru)->post(route('panel.schedules.import'))->assertForbidden();
    }

    public function test_lesson_times_follow_the_school_bell_table()
    {
        $this->teacher('Rina', 5);
        $file = $this->file(['X-1'], [['code' => 5, 'name' => 'Rina', 'subjects' => [10 => 'Biologi']]], [
            1 => [1 => ['X-1' => 5], 9 => ['X-1' => 5], 13 => ['X-1' => 5]],
            5 => [1 => ['X-1' => 5], 9 => ['X-1' => 5]],
        ], [1 => ['07.15', '8.00'], 8 => ['12.00', '12.45', '12.00', '13.00', 'Istirahat II'], 9 => ['12:45', '13.30', '13.00', '13.45']]);

        $this->actingAs($this->admin)->post(route('panel.schedules.import'), ['file' => $file])->assertSessionHasNoErrors();

        $at = fn (int $day, int $period) => Schedule::where(['day' => $day, 'period' => $period])->firstOrFail();
        $this->assertSame(['07:15:00', '08:00:00'], [$at(1, 1)->starts_at, $at(1, 1)->ends_at]);
        $this->assertSame(['07:15:00', '08:00:00'], [$at(5, 1)->starts_at, $at(5, 1)->ends_at]); // Jumat kosong: sama dengan Senin-Kamis
        $this->assertSame(['12:45:00', '13:30:00'], [$at(1, 9)->starts_at, $at(1, 9)->ends_at]);
        $this->assertSame(['13:00:00', '13:45:00'], [$at(5, 9)->starts_at, $at(5, 9)->ends_at]);
        $this->assertNull($at(1, 13)->starts_at); // jam ke-13 belum ada waktunya

        $this->actingAs($this->admin)->post(route('panel.schedules.import'), ['file' => $this->file(['X-1'], [['code' => 5, 'name' => 'Rina', 'subjects' => [10 => 'Biologi']]], [1 => [1 => ['X-1' => 5]]], [1 => ['08.00', '07.15'], 2 => ['07.15', '']])])
            ->assertSessionHasErrors('file');
        $errors = (string) session('errors')?->first('file');
        $this->assertStringContainsString('Jam pelajaran jam ke-1:', $errors);
        $this->assertStringContainsString('Jam pelajaran jam ke-2:', $errors);
    }

    public function test_manual_schedule_time_is_optional()
    {
        $teacher = $this->teacher('Rina');
        $subject = Subject::create(['name' => 'Biologi']);
        $slot = ['teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'day' => 1, 'period' => 1];

        $this->actingAs($this->admin)->post(route('panel.schedules.store', $this->classes['X-1']), $slot)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.schedules.store', $this->classes['X-1']), [...$slot, 'period' => 2, 'starts_at' => '07:30'])
            ->assertSessionHasErrors('ends_at');
    }
}
