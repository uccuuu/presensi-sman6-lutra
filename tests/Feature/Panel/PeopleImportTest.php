<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\PeopleSheet;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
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
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
        SimpleExcelWriter::create($path)->addRows($rows)->close();

        return new UploadedFile($path, 'siswa.xlsx', null, null, true);
    }

    /** @return list<array<string, mixed>> isi tabel di bawah judul dan keterangan berkas unduhan */
    private function sheet(string $path, string $name): array
    {
        return SimpleExcelReader::create($path, 'xlsx')->fromSheetName($name)->headerOnRow(2)->formatHeadersUsing(PeopleSheet::key(...))->getRows()->all();
    }

    public function test_students_are_imported_and_credentials_returned()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);

        // Kelas dipilih di halaman impor, bukan ditulis di Excel: semua baris masuk kelas itu.
        $response = $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['school_class_id' => $class->id, 'file' => $this->xlsx([
            ['Nama' => 'Andi', 'NISN' => 71234567, 'Jenis Kelamin' => 'L'],
            ['Nama' => 'Bunga', 'NISN' => '0080000002', 'Jenis Kelamin' => 'P'],
        ])]);

        $response->assertOk()->assertHeader('cache-control', 'no-store, private');
        $this->assertSame($class->id, User::where('username', '0071234567')->firstOrFail()->student?->school_class_id);
        $this->assertSame($class->id, User::where('username', '0080000002')->firstOrFail()->student?->school_class_id);
        $this->assertDatabaseHas('activity_log', ['description' => 'Impor 2 akun siswa ke kelas X-1']);

        // Tanpa kelas tetap boleh; kelas tahun ajaran lain ditolak.
        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['Nama' => 'Cici', 'NISN' => '0080000003', 'Jenis Kelamin' => 'P'],
        ])])->assertOk();
        $this->assertNull(User::where('username', '0080000003')->firstOrFail()->student?->school_class_id);
        $old = AcademicYear::create(['name' => '2025/2026', 'starts_on' => '2025-07-14', 'ends_on' => '2026-06-30']);
        $oldClass = SchoolClass::create(['academic_year_id' => $old->id, 'name' => 'X-9', 'grade' => 10]);
        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['school_class_id' => $oldClass->id, 'file' => $this->xlsx([
            ['Nama' => 'Dedi', 'NISN' => '0080000004', 'Jenis Kelamin' => 'L'],
        ])])->assertSessionHasErrors('school_class_id');

        $rows = $this->sheet($response->baseResponse->getFile()->getPathname(), 'Akun');
        $this->assertCount(2, $rows);
        $this->assertSame('0071234567', $rows[0]['username']);
        $this->assertNotEmpty($rows[0]['sandi_awal']);
    }

    public function test_valid_rows_are_saved_and_failed_rows_are_reported()
    {
        $response = $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['nama' => 'Andi', 'nisn' => '0071234567', 'jenis_kelamin' => 'L'],
            ['nama' => 'Budi', 'nisn' => '0071234568', 'jenis_kelamin' => 'X'],
            ['nama' => 'Cici', 'nisn' => '0071234569', 'jenis_kelamin' => 'P'],
        ])])->assertOk()->assertHeader('X-Import-Saved', '2')->assertHeader('X-Import-Failed', '1');

        $this->assertSame(['0071234567', '0071234569'], User::whereNot('id', $this->admin->id)->orderBy('username')->pluck('username')->all());

        $path = $response->baseResponse->getFile()->getPathname();
        $this->assertCount(2, $this->sheet($path, 'Akun'));
        $failed = $this->sheet($path, 'Gagal');
        $this->assertCount(1, $failed);
        $this->assertSame('3', (string) $failed[0]['baris']);
        $this->assertSame('Budi', $failed[0]['nama']);
        $this->assertStringContainsStringIgnoringCase('jenis kelamin', $failed[0]['alasan']);
    }

    public function test_template_has_dropdowns_examples_and_no_data_rows()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $response = $this->actingAs($this->admin)->get(route('panel.import.template', 'guru'))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();

        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('type="list"', $sheet);
        $this->assertStringContainsString('Pilihan', $sheet);
        $this->assertNotFalse($zip->locateName('xl/comments1.xml'));
        $zip->close();

        // Templat sudah bernomor dan bergaris seperti daftar sekolah, tetapi tanpa isian: tidak ada baris data.
        $rows = SimpleExcelReader::create($path, 'xlsx')->formatHeadersUsing(PeopleSheet::key(...))->getRows()->all();
        $this->assertSame(['no', 'kode_guru', 'nama', 'nip', 'jenis_kelamin', 'jabatan', 'wali_kelas'], array_keys($rows[0]));
        $this->assertSame([], array_filter($rows, fn (array $row) => ! PeopleSheet::blank($row)));
        $this->assertStringContainsString('<c r="D2" s="', $sheet); // sel NIP sudah berformat
        $choices = SimpleExcelReader::create($path, 'xlsx')->fromSheetName('Pilihan')->getRows()->all();
        $this->assertSame(['Laki-laki', 'Perempuan'], array_values(array_filter(array_column($choices, 'JENIS KELAMIN'))));
        $this->assertContains('X-1', array_column($choices, 'WALI KELAS'));
        $this->assertSame(['NO', 'KOLOM', 'WAJIB', 'CARA MENGISI', 'CONTOH'], SimpleExcelReader::create($path, 'xlsx')->fromSheetName('Petunjuk')->headerOnRow(2)->getHeaders());
    }

    public function test_full_gender_words_registered_rows_and_duplicate_nis()
    {
        $first = [
            ['Nama' => 'Andi Saputra', 'NISN' => '0071234567', 'NIS' => '2024001', 'Jenis Kelamin' => 'Laki-laki', 'Alamat' => 'Desa Baloli, Kec. Masamba, Kab. Luwu Utara'],
            ['Nama' => 'Cici', 'NISN' => '0071234569', 'NIS' => '2024002', 'Jenis Kelamin' => 'perempuan'],
        ];
        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx($first)])
            ->assertOk()->assertHeader('X-Import-Saved', '2');
        $this->assertDatabaseHas('students', ['nisn' => '0071234569', 'gender' => 'P']);
        $this->assertDatabaseHas('students', ['nisn' => '0071234567', 'address' => 'Desa Baloli, Kec. Masamba, Kab. Luwu Utara']);

        // Berkas yang sama diunggah lagi dengan satu baris baru: hanya baris baru yang masuk.
        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([...$first,
            ['Nama' => 'Dedi', 'NISN' => '0071234570', 'NIS' => '2024003', 'Jenis Kelamin' => 'L'],
            ['Nama' => 'Eka', 'NISN' => '0071234571', 'NIS' => '2024001', 'Jenis Kelamin' => 'P'],
        ])])->assertOk()->assertHeader('X-Import-Saved', '1')->assertHeader('X-Import-Existing', '2')->assertHeader('X-Import-Failed', '1');
        $this->assertDatabaseMissing('students', ['nisn' => '0071234571']);

        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx($first)])
            ->assertSessionHasErrors('file');
        $this->assertStringContainsString('sudah terdaftar', session('errors')->first('file'));
    }

    public function test_nothing_is_saved_when_every_row_fails()
    {
        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['nama' => 'Andi', 'nisn' => '0071234567', 'jenis_kelamin' => 'L'],
            ['nama' => 'Budi', 'nisn' => '0071234567', 'jenis_kelamin' => 'L'],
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
            ['NO', 'NAMA *', 'NISN *', 'NIS', 'JENIS KELAMIN *', 'TEMPAT LAHIR', 'TANGGAL LAHIR', 'AGAMA', 'ALAMAT'],
            SimpleExcelReader::create($path, 'xlsx')->getHeaders(),
        );
        $this->assertCount(9, SimpleExcelReader::create($path, 'xlsx')->fromSheetName('Petunjuk')->headerOnRow(2)->getRows()->all());

        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($guru)->get(route('panel.import.template', 'siswa'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('panel.staff.index', ['jenis' => 'pegawai']))
            ->assertInertia(fn ($page) => $page->component('panel/staff')->where('importColumns.2.key', 'nip')->where('importColumns.2.required', true)->has('importColumns', 4));
        $this->actingAs($this->admin)->get(route('panel.students.index'))
            ->assertInertia(fn ($page) => $page->has('importColumns', 9)->where('importColumns.0.label', 'No')->where('importColumns.1.label', 'Nama'));
    }

    public function test_student_biodata_is_imported_with_readable_headers_and_dates()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);

        $this->actingAs($this->admin)->post(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['Nama' => 'Andi', 'NISN' => '0071234567', 'NIS' => 2401, 'Jenis Kelamin' => 'L',
                'Tempat Lahir' => 'Masamba', 'Tanggal Lahir' => '14/05/2009', 'Agama' => 'islam', 'Alamat' => 'Jl. Poros Masamba'],
            ['Nama' => 'Bunga', 'NISN' => '0071234568', 'NIS' => '', 'Jenis Kelamin' => 'P',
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
            ['Nama' => 'Bu Rina', 'NIP' => '198001012005012003', 'Jenis Kelamin' => 'P', 'Jabatan' => 'Wakasek kurikulum', 'Kode Guru' => '', 'Wali Kelas' => 'X-1'],
            ['Nama' => 'Pak Andi', 'NIP' => '198101012006011004', 'Jenis Kelamin' => 'L', 'Jabatan' => 'Guru mata pelajaran', 'Kode Guru' => 7, 'Wali Kelas' => ''],
            ['Nama' => 'Pak Dedi', 'NIP' => '198101012006011005', 'Jenis Kelamin' => 'L', 'Jabatan' => '', 'Kode Guru' => '', 'Wali Kelas' => ''],
        ])])->assertOk();
        $this->assertDatabaseHas('teachers', ['nip' => '198001012005012003', 'position' => 'Wakasek kurikulum']);
        $this->assertDatabaseHas('teachers', ['nip' => '198101012006011004', 'position' => 'Guru mata pelajaran', 'code' => 7]);
        $this->assertDatabaseMissing('teachers', ['nip' => '198101012006011005']); // jabatan guru wajib

        // Jenis kelamin guru wajib.
        $this->actingAs($this->admin)->post(route('panel.import.store', 'guru'), ['file' => $this->xlsx([
            ['Nama' => 'Pak Budi', 'NIP' => '198301012008011006', 'Jenis Kelamin' => ''],
        ])])->assertSessionHasErrors('file');

        $rina = User::where('username', '198001012005012003')->firstOrFail();
        $this->assertTrue($rina->hasRole(Role::WaliKelas->value));
        $this->assertSame($rina->teacher?->id, $class->fresh()?->homeroom_teacher_id);
        $this->assertFalse(User::where('username', '198101012006011004')->firstOrFail()->hasRole(Role::WaliKelas->value));

        // Kelas yang sudah punya wali kelas ditolak.
        $this->actingAs($this->admin)->post(route('panel.import.store', 'guru'), ['file' => $this->xlsx([
            ['Nama' => 'Bu Sari', 'NIP' => '198201012007012005', 'Jenis Kelamin' => 'P', 'Jabatan' => 'Guru mata pelajaran', 'Wali Kelas' => 'X-1'],
        ])])->assertSessionHasErrors('file');
        $this->assertStringContainsString('belum punya wali kelas', session('errors')->first('file'));
    }

    public function test_dialog_gets_json_errors_and_the_old_page_is_gone()
    {
        $this->actingAs($this->admin)->postJson(route('panel.import.store', 'siswa'), ['file' => $this->xlsx([
            ['Nama' => 'Andi', 'NISN' => '0071234567', 'Jenis Kelamin' => 'X'],
        ])])->assertStatus(422)->assertJsonPath('errors.file.0', fn (string $message) => str_contains($message, 'Baris 2'));

        $this->actingAs($this->admin)->postJson(route('panel.import.store', 'siswa'), ['school_class_id' => 999, 'file' => $this->xlsx([
            ['Nama' => 'Andi', 'NISN' => '0071234567', 'Jenis Kelamin' => 'L'],
        ])])->assertStatus(422)->assertJsonValidationErrors('school_class_id');

        $this->assertFalse(Route::has('panel.import.index'));
        $this->assertSame(0, User::whereHas('student')->count());
    }
}
