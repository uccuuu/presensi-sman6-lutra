<?php

namespace App\Http\Controllers\Panel;

use App\Actions\CreatePerson;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\PeopleSheet;
use App\Support\SheetStyle;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\SimpleExcel\SimpleExcelReader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor massal dari Excel/CSV (FR-DATA-01, FR-DATA-02) lewat dialog di Data siswa dan Data GTK. Baris yang valid
 * disimpan; baris yang salah dilewati dan dilaporkan beserta alasannya. Hasilnya berkas berisi username dan
 * sandi awal (lembar Akun) dan daftar baris gagal (lembar Gagal), diunduh sekali dan tidak disimpan di server.
 */
class PeopleImportController extends Controller
{
    public function template(string $kind): BinaryFileResponse
    {
        Gate::authorize('manage-accounts');

        return response()
            ->download(PeopleSheet::writeTemplate($kind, $kind === 'guru' ? $this->openHomerooms() : []), 'templat-'.PeopleSheet::slug($kind).'.xlsx', ['Cache-Control' => 'no-store'])
            ->setPrivate()->deleteFileAfterSend();
    }

    public function store(Request $request, string $kind, CreatePerson $createPerson): RedirectResponse|JsonResponse|BinaryFileResponse
    {
        Gate::authorize('manage-accounts');
        $role = ['guru' => Role::Guru, 'pegawai' => Role::Pegawai, 'siswa' => Role::Siswa][$kind];

        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:xlsx,csv,txt'],
            'school_class_id' => ['nullable', 'integer', Rule::exists('school_classes', 'id')
                ->where(fn ($query) => $query->whereIn('academic_year_id', AcademicYear::where('is_active', true)->select('id')))],
        ], ['school_class_id.exists' => 'Kelas harus kelas di tahun ajaran aktif.']);
        $targetClass = $kind === 'siswa' ? ($request->integer('school_class_id') ?: null) : null;
        $file = $request->file('file');
        $type = $file?->getClientOriginalExtension() === 'xlsx' ? 'xlsx' : 'csv';
        $identifierColumn = $kind === 'siswa' ? 'nisn' : 'nip';

        $rows = SimpleExcelReader::create((string) $file?->getRealPath(), $type)
            ->formatHeadersUsing(PeopleSheet::key(...))
            ->take(PeopleSheet::MAX_ROWS + 1)
            ->getRows()
            ->map(fn (array $row) => PeopleSheet::normalize($row, $kind))
            ->values()
            ->reject(PeopleSheet::blank(...)) // templat sudah bernomor sampai ratusan baris
            ->all();

        if ($rows === [] || count($rows) > PeopleSheet::MAX_ROWS) {
            return $this->fail($request, 'Berkas harus berisi 1 sampai '.PeopleSheet::MAX_ROWS.' baris data.');
        }

        // Unggah ulang berkas yang sama: baris yang NISN/NIP dan namanya sudah persis terdaftar dilewati, bukan gagal.
        $sameName = fn (string $a, string $b) => Str::of($a)->squish()->lower()->toString() === Str::of($b)->squish()->lower()->toString();
        $registered = User::whereIn('username', array_map(fn (array $row) => Str::lower((string) ($row[$identifierColumn] ?? '')), $rows))
            ->pluck('name', 'username');
        $existing = array_filter($rows, fn (array $row) => ($name = $registered->get(Str::lower((string) ($row[$identifierColumn] ?? '')))) !== null
            && $sameName((string) $name, (string) ($row['nama'] ?? '')));
        $rows = array_diff_key($rows, $existing);

        $classes = SchoolClass::inActiveYear()->pluck('id', 'name');

        $validator = $this->validator($rows, $kind, $identifierColumn);

        // Kumpulkan alasan per baris; nomor baris mengikuti Excel (baris 1 adalah judul kolom).
        $problems = [];
        foreach ($validator->errors()->messages() as $key => $errors) {
            $problems[(int) explode('.', $key)[1]][] = $errors[0];
        }
        ksort($problems);
        $failed = array_map(fn (int $index, array $errors) => [
            'baris' => (string) ($index + 2),
            'nama' => (string) ($rows[$index]['nama'] ?? ''),
            'alasan' => implode(' ', array_unique($errors)),
        ], array_keys($problems), $problems);
        $valid = array_values(array_diff_key($rows, $problems));

        if ($valid === []) {
            return $this->fail($request, $failed === []
                ? 'Semua '.count($existing).' baris sudah terdaftar. Tidak ada data baru.'
                : collect($failed)->take(20)->map(fn (array $row) => "Baris {$row['baris']}: {$row['alasan']}")->implode("\n"));
        }

        $credentials = DB::transaction(fn () => array_map(function (array $row) use ($role, $createPerson, $identifierColumn, $classes, $targetClass) {
            [$user, $password] = $createPerson($role, [
                'name' => $row['nama'],
                'identifier' => (string) $row[$identifierColumn],
                'gender' => ($row['jenis_kelamin'] ?? '') ?: null,
                'position' => ($row['jabatan'] ?? '') ?: null,
                'code' => ($row['kode_guru'] ?? '') === '' ? null : (int) $row['kode_guru'],
                'school_class_id' => $targetClass,
                'nis' => ($row['nis'] ?? '') ?: null,
                'birth_place' => ($row['tempat_lahir'] ?? '') ?: null,
                'birth_date' => $row['tanggal_lahir'] ?? null,
                'religion' => $row['agama'] ?? null,
                'address' => ($row['alamat'] ?? '') ?: null,
            ]);
            if (($row['wali_kelas'] ?? '') !== '' && $user->teacher) {
                $user->assignRole(Role::WaliKelas->value);
                SchoolClass::whereKey($classes->get($row['wali_kelas']))->update(['homeroom_teacher_id' => $user->teacher->id]);
            }

            return ['nama' => $user->name, 'username' => $user->username, 'sandi_awal' => $password];
        }, $valid));

        $className = $targetClass ? $classes->search($targetClass) : false;
        activity('akun')->causedBy($request->user())->log('Impor '.count($credentials).' akun '.PeopleSheet::LABELS[$kind].($className ? " ke kelas {$className}" : '').($failed ? ', '.count($failed).' baris gagal' : ''));

        $response = $this->download("akun-{PeopleSheet::slug($kind)}-".now()->format('Ymd-His').'.xlsx', $credentials, $failed);
        // Dibaca dialog impor untuk menampilkan ringkasan tanpa membuka berkas.
        $response->headers->set('X-Import-Saved', (string) count($credentials));
        $response->headers->set('X-Import-Failed', (string) count($failed));
        $response->headers->set('X-Import-Existing', (string) count($existing));

        return $response;
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private function validator(array $rows, string $kind, string $identifierColumn): ValidatorContract
    {
        return Validator::make(['rows' => $rows], [
            'rows.*.nama' => ['required', 'string', 'max:150'],
            "rows.*.{$identifierColumn}" => ['required', 'alpha_num', 'max:30', 'distinct',
                Rule::unique('users', 'username'),
                Rule::unique(['siswa' => 'students', 'guru' => 'teachers', 'pegawai' => 'staff'][$kind], $identifierColumn)],
            'rows.*.jenis_kelamin' => in_array($kind, ['siswa', 'guru'], true) ? ['required', 'in:L,P'] : ['nullable', 'in:L,P'],
            'rows.*.jabatan' => [$kind === 'guru' ? 'required' : 'nullable', 'string', 'max:100'],
            'rows.*.kode_guru' => ['nullable', 'integer', 'between:1,999', 'distinct', Rule::unique('teachers', 'code')],
            'rows.*.nis' => ['nullable', 'alpha_num', 'max:30', 'distinct', Rule::unique('students', 'nis')],
            'rows.*.tempat_lahir' => ['nullable', 'string', 'max:100'],
            'rows.*.tanggal_lahir' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'rows.*.agama' => ['nullable', Rule::in(PeopleSheet::RELIGIONS)],
            'rows.*.alamat' => ['nullable', 'string', 'max:255'],
            'rows.*.wali_kelas' => ['nullable', 'distinct', Rule::in($this->openHomerooms())],
        ], [
            'rows.*.tanggal_lahir.date_format' => 'Tanggal lahir harus sel tanggal Excel atau berformat 14/05/2009.',
            'rows.*.wali_kelas.in' => 'Wali kelas harus nama kelas di tahun ajaran aktif yang belum punya wali kelas.',
            'rows.*.nis.unique' => 'NIS sudah dipakai siswa lain.',
            'rows.*.kode_guru.unique' => 'Kode guru sudah dipakai guru lain.',
            "rows.*.{$identifierColumn}.alpha_num" => 'Kolom :attribute hanya boleh angka/huruf. Jika berasal dari sel angka panjang, format kolom sebagai Teks lalu ketik ulang.',
        ], [
            'rows.*.nama' => 'nama', "rows.*.{$identifierColumn}" => Str::upper($identifierColumn),
            'rows.*.jenis_kelamin' => 'jenis kelamin (Laki-laki/Perempuan)', 'rows.*.jabatan' => 'jabatan', 'rows.*.kode_guru' => 'kode guru',
            'rows.*.nis' => 'NIS', 'rows.*.tempat_lahir' => 'tempat lahir', 'rows.*.tanggal_lahir' => 'tanggal lahir',
            'rows.*.agama' => 'agama ('.implode(', ', PeopleSheet::RELIGIONS).')', 'rows.*.alamat' => 'alamat', 'rows.*.wali_kelas' => 'wali kelas',
        ]);
    }

    /** Dialog impor di halaman data memakai fetch (JSON); formulir biasa tetap dialihkan kembali dengan galat. */
    private function fail(Request $request, string $message): RedirectResponse|JsonResponse
    {
        return $request->wantsJson()
            ? response()->json(['message' => 'Berkas belum bisa diimpor.', 'errors' => ['file' => [$message]]], 422)
            : back()->withErrors(['file' => $message]);
    }

    /**
     * Berkas sementara dihapus setelah terkirim.
     *
     * @param  non-empty-list<array<string, string>>  $rows
     * @param  array<int, array<string, string>>  $failed  baris impor yang gagal, ditulis di lembar Gagal
     */
    private function download(string $filename, array $rows, array $failed): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Akun');
        // Nama dari berkas impor ditulis sebagai teks, bukan rumus (SheetStyle tidak membuat rumus dari isian).
        $headings = array_keys($rows[0]);
        SheetStyle::table($writer, $options, 0, 'DAFTAR AKUN BARU - '.SheetStyle::SCHOOL,
            'Sandi awal hanya ditampilkan di berkas ini. Simpan dengan aman dan bagikan ke pemilik akun masing-masing.',
            array_map(fn (string $key) => Str::upper(str_replace('_', ' ', $key)), $headings), array_map(array_values(...), $rows),
            left: array_keys(array_intersect($headings, ['nama'])), widths: array_map(fn (string $key) => $key === 'nama' ? 34 : 20, $headings));
        if ($failed !== []) {
            $writer->addNewSheetAndMakeItCurrent()->setName('Gagal');
            SheetStyle::table($writer, $options, 1, 'BARIS YANG GAGAL DIIMPOR', 'Perbaiki baris berikut di berkas lalu unggah ulang.',
                ['BARIS', 'NAMA', 'ALASAN'], array_map(array_values(...), $failed), left: [1, 2], widths: [8, 34, 90]);
        }
        $writer->close();

        return response()->download($path, $filename, ['Cache-Control' => 'no-store'])->setPrivate()->deleteFileAfterSend();
    }

    /**
     * Satu kelas satu wali kelas: hanya kelas tahun ajaran aktif yang belum punya wali yang bisa diisi lewat impor.
     *
     * @return array<int, string>
     */
    private function openHomerooms(): array
    {
        return SchoolClass::inActiveYear()->whereNull('homeroom_teacher_id')->orderBy('name')->pluck('name')->all();
    }
}
