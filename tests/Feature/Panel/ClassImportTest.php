<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Tests\TestCase;

class ClassImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
    }

    private function teacher(string $name, string $nip): Teacher
    {
        return User::factory()->create(['name' => $name])->assignRole(Role::Guru->value)->teacher()->create(['nip' => $nip]);
    }

    /** @param  list<array<string, string|int>>  $rows */
    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kelas').'.xlsx';
        SimpleExcelWriter::create($path)->addRows($rows)->close();

        return new UploadedFile($path, 'kelas.xlsx', null, null, true);
    }

    private function year(bool $active = true): AcademicYear
    {
        return AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => $active]);
    }

    public function test_classes_are_imported_like_the_form_and_homeroom_gets_the_role()
    {
        $year = $this->year();
        SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $rina = $this->teacher('Rina Sari, S.Pd.', '1981');
        $this->teacher('Budi', '1982');
        $budi2 = $this->teacher('Budi', '1983');

        $this->actingAs($this->admin)->post(route('panel.classes.import'), ['file' => $this->xlsx([
            ['Nama Kelas' => 'X-2', 'Tingkat' => '10', 'Wali Kelas' => 'rina sari, s.pd.'],
            ['Nama Kelas' => 'XI-1', 'Tingkat' => 'XI', 'Wali Kelas' => '1983'],
            ['Nama Kelas' => 'XII-1', 'Tingkat' => 12, 'Wali Kelas' => ''],
        ])])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('school_classes', ['academic_year_id' => $year->id, 'name' => 'X-2', 'grade' => 10, 'homeroom_teacher_id' => $rina->id]);
        $this->assertDatabaseHas('school_classes', ['name' => 'XI-1', 'grade' => 11, 'homeroom_teacher_id' => $budi2->id]);
        $this->assertDatabaseHas('school_classes', ['name' => 'XII-1', 'grade' => 12, 'homeroom_teacher_id' => null]);
        $this->assertTrue($rina->user?->hasRole(Role::WaliKelas->value));
    }

    public function test_school_style_headings_and_numbered_empty_rows_are_read()
    {
        $this->year();
        $this->teacher('Rina', '1981');

        $this->actingAs($this->admin)->post(route('panel.classes.import'), ['file' => $this->xlsx([
            ['NO' => 1, 'KELAS *' => 'X-1', 'TINGKAT *' => 'X', 'WALI KELAS' => 'Rina'],
            ['NO' => 2, 'KELAS *' => '', 'TINGKAT *' => '', 'WALI KELAS' => ''],
        ])])->assertSessionHasNoErrors();

        $this->assertSame(['X-1'], SchoolClass::pluck('name')->all());
    }

    public function test_one_wrong_row_cancels_the_file()
    {
        $year = $this->year();
        $rina = $this->teacher('Rina', '1981');
        $this->teacher('Budi', '1982');
        $this->teacher('Budi', '1983');
        SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $rina->id]);

        $this->actingAs($this->admin)->post(route('panel.classes.import'), ['file' => $this->xlsx([
            ['Nama Kelas' => 'X-2', 'Tingkat' => '10', 'Wali Kelas' => ''],
            ['Nama Kelas' => 'x-1', 'Tingkat' => '10', 'Wali Kelas' => ''],
            ['Nama Kelas' => 'X-3', 'Tingkat' => '13', 'Wali Kelas' => ''],
            ['Nama Kelas' => 'X-4', 'Tingkat' => '10', 'Wali Kelas' => 'Budi'],
            ['Nama Kelas' => 'X-5', 'Tingkat' => '10', 'Wali Kelas' => 'Rina'],
            ['Nama Kelas' => 'X-6', 'Tingkat' => '10', 'Wali Kelas' => 'Pak Tono'],
        ])])->assertSessionHasErrors('file');

        $errors = (string) session('errors')?->first('file');
        $this->assertStringContainsString('Baris 3: kelas x-1 sudah ada', $errors);
        $this->assertStringContainsString('Baris 4: tingkat harus 10, 11, atau 12.', $errors);
        $this->assertStringContainsString('Baris 5: ada dua guru bernama Budi', $errors);
        $this->assertStringContainsString('Baris 6: Rina sudah menjadi wali kelas lain.', $errors);
        $this->assertStringContainsString('Baris 7: wali kelas Pak Tono tidak ada', $errors);
        $this->assertSame(1, SchoolClass::count());
    }

    public function test_template_has_the_form_columns_and_teacher_choices()
    {
        $this->year();
        $this->teacher('Rina Sari, S.Pd.', '1981');
        $response = $this->actingAs($this->admin)->get(route('panel.classes.template'))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();

        $this->assertSame(['NO', 'KELAS *', 'TINGKAT *', 'WALI KELAS'], SimpleExcelReader::create($path, 'xlsx')->getHeaders());
        $choices = SimpleExcelReader::create($path, 'xlsx')->fromSheetName('Pilihan')->getRows()->all();
        $this->assertSame(['10', '11', '12'], array_map('strval', array_values(array_filter(array_column($choices, 'TINGKAT')))));
        $this->assertContains('Rina Sari, S.Pd.', array_column($choices, 'WALI KELAS'));

        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($guru)->get(route('panel.classes.template'))->assertForbidden();
    }

    public function test_unused_year_is_deleted_with_its_empty_classes_but_used_year_is_kept()
    {
        $wrong = $this->year();
        $class = SchoolClass::create(['academic_year_id' => $wrong->id, 'name' => 'X-1', 'grade' => 10]);
        $teacher = $this->teacher('Rina', '1981');
        Schedule::create(['school_class_id' => $class->id, 'teacher_id' => $teacher->id, 'subject_id' => Subject::create(['name' => 'Biologi'])->id, 'day' => 1, 'period' => 1]);

        $used = AcademicYear::create(['name' => '2025/2026', 'starts_on' => '2025-07-14', 'ends_on' => '2026-06-30']);
        $usedClass = SchoolClass::create(['academic_year_id' => $used->id, 'name' => 'X-1', 'grade' => 10]);
        $student = User::factory()->create()->assignRole(Role::Siswa->value);
        $student->student()->create(['nisn' => '0071234567', 'gender' => 'L', 'school_class_id' => $usedClass->id]);

        $this->actingAs($this->admin)->get(route('panel.students.index', ['tab' => 'kelas']))
            ->assertInertia(fn ($page) => $page->where('years.0.usage', null)->where('years.1.usage', 'sudah dipakai siswa'));

        $this->actingAs($this->admin)->delete(route('panel.years.destroy', $used));
        $this->assertModelExists($used);

        $this->actingAs($this->admin)->delete(route('panel.years.destroy', $wrong))->assertSessionHasNoErrors();
        $this->assertModelMissing($wrong);
        $this->assertModelMissing($class);
        $this->assertSame(0, Schedule::count());
    }
}
