<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Tests\TestCase;

class PeopleImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
        SimpleExcelWriter::create($path)->addRows($rows)->close();

        return new UploadedFile($path, 'siswa.xlsx', null, null, true);
    }

    public function test_students_are_imported_and_credentials_returned()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);

        $response = $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['Nama' => 'Andi', 'NISN' => 71234567, 'Jenis Kelamin' => 'L', 'Kelas' => 'X-1'],
            ['Nama' => 'Bunga', 'NISN' => '0080000002', 'Jenis Kelamin' => 'P', 'Kelas' => ''],
        ])]);

        $response->assertOk()->assertHeader('cache-control', 'no-store, private');
        $this->assertSame($class->id, User::where('username', '0071234567')->firstOrFail()->student?->school_class_id);
        $this->assertTrue(User::where('username', '0080000002')->exists());

        $rows = SimpleExcelReader::create($response->baseResponse->getFile()->getPathname(), 'xlsx')->getRows()->all();
        $this->assertCount(2, $rows);
        $this->assertSame('0071234567', $rows[0]['username']);
        $this->assertNotEmpty($rows[0]['sandi_awal']);
    }

    public function test_one_bad_row_cancels_the_whole_import()
    {
        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['nama' => 'Andi', 'nisn' => '0071234567', 'jenis_kelamin' => 'L', 'kelas' => ''],
            ['nama' => 'Budi', 'nisn' => '0071234567', 'jenis_kelamin' => 'X', 'kelas' => 'XII-9'],
        ])])->assertSessionHasErrors('file');

        $this->assertSame(1, User::count());
        $this->assertStringContainsString('Baris 3', session('errors')->first('file'));
    }

    public function test_long_nip_from_a_number_cell_is_rejected()
    {
        $this->actingAs($this->admin)->post(route('panel.import.store', 'guru'), ['file' => $this->xlsx([
            ['nama' => 'Bu Rina', 'nip' => 198001012005012003.0, 'jenis_kelamin' => 'P'],
        ])])->assertSessionHasErrors('file');
    }

    public function test_template_download_and_access()
    {
        $response = $this->actingAs($this->admin)->get(route('panel.import.template', 'siswa'))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $this->assertSame(
            ['Nama', 'NISN', 'NIS', 'Jenis Kelamin', 'Kelas', 'Tempat Lahir', 'Tanggal Lahir', 'Agama', 'Alamat'],
            SimpleExcelReader::create($path, 'xlsx')->getHeaders(),
        );
        $this->assertCount(9, SimpleExcelReader::create($path, 'xlsx')->fromSheetName('Petunjuk')->getRows()->all());

        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($guru)->get(route('panel.import.template', 'siswa'))->assertForbidden();
        $this->actingAs($guru)->get(route('panel.import.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('panel.import.index', ['jenis' => 'pegawai']))
            ->assertInertia(fn ($page) => $page->component('panel/import')->where('kind', 'pegawai')->where('columns.1.key', 'nip')->where('columns.1.required', true)->has('columns', 3));
    }

    public function test_student_biodata_is_imported_with_readable_headers_and_dates()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);

        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['Nama' => 'Andi', 'NISN' => '0071234567', 'NIS' => 2401, 'Jenis Kelamin' => 'L', 'Kelas' => 'X-1',
                'Tempat Lahir' => 'Masamba', 'Tanggal Lahir' => '14/05/2009', 'Agama' => 'islam', 'Alamat' => 'Jl. Poros Masamba'],
            ['Nama' => 'Bunga', 'NISN' => '0071234568', 'NIS' => '', 'Jenis Kelamin' => 'P', 'Kelas' => '',
                'Tempat Lahir' => '', 'Tanggal Lahir' => new \DateTimeImmutable('2009-01-02'), 'Agama' => '', 'Alamat' => ''],
        ])])->assertOk();

        $andi = User::where('username', '0071234567')->firstOrFail()->student;
        $this->assertSame('2401', $andi?->nis);
        $this->assertSame('Masamba', $andi?->birth_place);
        $this->assertSame('2009-05-14', $andi?->birth_date?->toDateString());
        $this->assertSame('Islam', $andi?->religion);
        $this->assertSame('2009-01-02', User::where('username', '0071234568')->firstOrFail()->student?->birth_date?->toDateString());
    }

    public function test_invalid_biodata_is_reported_per_row()
    {
        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['Nama' => 'Andi', 'NISN' => '0071234567', 'Jenis Kelamin' => 'L', 'Tanggal Lahir' => '31/02/2009', 'Agama' => 'Islam'],
            ['Nama' => 'Budi', 'NISN' => '0071234568', 'Jenis Kelamin' => 'L', 'Tanggal Lahir' => '', 'Agama' => 'Lainnya'],
        ])])->assertSessionHasErrors('file');

        $errors = session('errors')->first('file');
        $this->assertStringContainsString('Baris 2: Tanggal lahir harus sel tanggal Excel', $errors);
        $this->assertStringContainsString('Baris 3:', $errors);
        $this->assertSame(1, User::count());
    }

    public function test_teacher_import_sets_homeroom_class_and_role()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);

        $this->actingAs($this->admin)->post(route('panel.import.store', 'guru'), ['file' => $this->xlsx([
            ['Nama' => 'Bu Rina', 'NIP' => '198001012005012003', 'Jenis Kelamin' => 'P', 'Wali Kelas' => 'X-1'],
            ['Nama' => 'Pak Andi', 'NIP' => '198101012006011004', 'Jenis Kelamin' => 'L', 'Wali Kelas' => ''],
        ])])->assertOk();

        $rina = User::where('username', '198001012005012003')->firstOrFail();
        $this->assertTrue($rina->hasRole(Role::WaliKelas->value));
        $this->assertSame($rina->teacher?->id, $class->fresh()?->homeroom_teacher_id);
        $this->assertFalse(User::where('username', '198101012006011004')->firstOrFail()->hasRole(Role::WaliKelas->value));

        // Kelas yang sudah punya wali kelas ditolak.
        $this->actingAs($this->admin)->post(route('panel.import.store', 'guru'), ['file' => $this->xlsx([
            ['Nama' => 'Bu Sari', 'NIP' => '198201012007012005', 'Jenis Kelamin' => 'P', 'Wali Kelas' => 'X-1'],
        ])])->assertSessionHasErrors('file');
        $this->assertStringContainsString('belum punya wali kelas', session('errors')->first('file'));
    }
}
