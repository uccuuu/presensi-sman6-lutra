<?php

namespace App\Http\Controllers\Panel;

use App\Actions\CreatePerson;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Comment\Comment;
use OpenSpout\Common\Entity\Comment\TextRun;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\Common\Helper\CellHelper;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Validation\CellReference;
use OpenSpout\Writer\XLSX\Validation\Rules\CustomValidationRule;
use OpenSpout\Writer\XLSX\Validation\Rules\DateValidationRule;
use OpenSpout\Writer\XLSX\Validation\Rules\ListValidationRule;
use OpenSpout\Writer\XLSX\Validation\ValidationDisplay;
use OpenSpout\Writer\XLSX\Validation\ValidationOperator;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor massal dari Excel/CSV (FR-DATA-01, FR-DATA-02) lewat dialog di Data siswa dan Data GTK. Baris yang valid
 * disimpan; baris yang salah dilewati dan dilaporkan beserta alasannya. Hasilnya berkas berisi username dan
 * sandi awal (lembar Akun) dan daftar baris gagal (lembar Gagal), diunduh sekali dan tidak disimpan di server.
 */
class PeopleImportController extends Controller
{
    private const MAX_ROWS = 1500;

    public function template(string $kind): BinaryFileResponse
    {
        Gate::authorize('manage-accounts');

        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $columns = self::columns($kind);
        $choices = array_filter([
            'jenis_kelamin' => array_values(self::GENDERS),
            'agama' => self::RELIGIONS,
            'wali_kelas' => $kind === 'guru' ? $this->openHomerooms() : [],
        ]);
        $last = self::MAX_ROWS + 1;
        $options = new XlsxOptions;
        $options->setColumnWidth(24, ...range(1, count($columns)));

        // Dropdown dan batas isian per kolom, untuk baris data 2 sampai MAX_ROWS + 1. Pilihan ditaruh di lembar
        // "Pilihan" supaya tidak terkena batas 255 karakter daftar langsung di Excel.
        $listColumn = 0;
        foreach ($columns as $index => $column) {
            $display = new ValidationDisplay(promptTitle: $column['label'], prompt: 'Contoh: '.$column['example'], errorTitle: $column['label'], error: $column['hint']);
            if (isset($choices[$column['key']])) {
                $source = new CellReference($listColumn, 2, $listColumn, count($choices[$column['key']]) + 1, sheetName: 'Pilihan');
                $options->addValidation($index, 2, $index, $last, new ListValidationRule($source), $display);
                $listColumn++;
            } elseif (in_array($column['key'], ['nisn', 'nis', 'nip'], true)) {
                // Excel mengubah 0071234567 menjadi angka 71234567 (dan membulatkan NIP 18 digit); wajibkan teks.
                $cell = CellHelper::getColumnLettersFromColumnIndex($index).'2';
                $options->addValidation($index, 2, $index, $last, new CustomValidationRule("ISTEXT({$cell})"), new ValidationDisplay(
                    promptTitle: $column['label'], prompt: "Ketik tanda petik di depan, contoh: '{$column['example']}",
                    errorTitle: $column['label'], error: "Nomor harus diketik sebagai teks. Ketik tanda petik di depan, contoh: '{$column['example']}",
                ));
            } elseif ($column['key'] === 'tanggal_lahir') {
                $options->addValidation($index, 2, $index, $last, new DateValidationRule(ValidationOperator::Between, new \DateTimeImmutable('1940-01-01'), new \DateTimeImmutable('today')), $display);
            }
        }

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Data');
        $writer->addRow(new Row(array_map(fn (array $column) => Cell::fromValue($column['label'])
            ->withStyle((new Style)->withFontBold(true))
            ->withComment(new Comment(width: '180pt', height: '60pt', textRuns: [new TextRun($column['hint'].'. Contoh: '.$column['example'])])), $columns)));
        // Lembar Petunjuk dan Pilihan hanya bantuan; impor hanya membaca lembar pertama.
        $writer->addNewSheetAndMakeItCurrent()->setName('Petunjuk');
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Isi', 'Contoh'], (new Style)->withFontBold(true)));
        foreach ($columns as $column) {
            $writer->addRow(Row::fromValues([$column['label'], $column['required'] ? 'Ya' : 'Tidak', $column['hint'], $column['example']], detectFormulas: false));
        }
        $writer->addNewSheetAndMakeItCurrent()->setName('Pilihan');
        $lists = array_values(array_filter(array_map(fn (array $column) => $choices[$column['key']] ?? null, $columns)));
        $labels = array_values(array_filter(array_map(fn (array $column) => isset($choices[$column['key']]) ? $column['label'] : null, $columns)));
        $writer->addRow(Row::fromValuesWithStyle($labels, (new Style)->withFontBold(true)));
        for ($i = 0; $i < max(array_map('count', $lists ?: [[]])); $i++) {
            $writer->addRow(Row::fromValues(array_map(fn (array $list) => $list[$i] ?? '', $lists), detectFormulas: false));
        }
        $writer->close();

        return response()->download($path, "templat-{$this->slug($kind)}.xlsx", ['Cache-Control' => 'no-store'])->setPrivate()->deleteFileAfterSend();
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
            // "Kabupaten/Kota" menjadi kunci kabupaten.
            ->formatHeadersUsing(fn (string $header) => Str::of($header)->before('/')->trim()->lower()->replace(' ', '_')->toString())
            ->take(self::MAX_ROWS + 1)
            ->getRows()
            ->map(fn (array $row) => array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row))
            ->map(fn (array $row) => [...$row, $identifierColumn => $this->identifier($row[$identifierColumn] ?? null, $kind)])
            ->map(fn (array $row) => array_key_exists('jenis_kelamin', $row) ? [...$row, 'jenis_kelamin' => $this->gender($row['jenis_kelamin'])] : $row)
            ->map(fn (array $row) => $kind === 'siswa' ? [...$row,
                'nis' => $this->identifier($row['nis'] ?? null, 'nis'),
                'tanggal_lahir' => $this->date($row['tanggal_lahir'] ?? null),
                'agama' => ($row['agama'] ?? '') === '' ? null : Str::ucfirst(Str::lower((string) $row['agama'])),
            ] : $row)
            ->values()
            ->all();

        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            return $this->fail($request, 'Berkas harus berisi 1 sampai '.self::MAX_ROWS.' baris data.');
        }

        // Unggah ulang berkas yang sama: baris yang NISN/NIP dan namanya sudah persis terdaftar dilewati, bukan gagal.
        $sameName = fn (string $a, string $b) => Str::of($a)->squish()->lower()->toString() === Str::of($b)->squish()->lower()->toString();
        $registered = User::whereIn('username', array_map(fn (array $row) => Str::lower((string) ($row[$identifierColumn] ?? '')), $rows))
            ->pluck('name', 'username');
        $existing = array_filter($rows, fn (array $row) => ($name = $registered->get(Str::lower((string) ($row[$identifierColumn] ?? '')))) !== null
            && $sameName((string) $name, (string) ($row['nama'] ?? '')));
        $rows = array_diff_key($rows, $existing);

        $activeClasses = AcademicYear::where('is_active', true)->first()?->hasMany(SchoolClass::class)->get() ?? collect();
        $classes = $activeClasses->pluck('id', 'name');
        // Satu kelas satu wali kelas: hanya kelas yang belum punya wali yang bisa diisi lewat impor.
        $openHomerooms = $activeClasses->whereNull('homeroom_teacher_id')->pluck('name')->all();

        $validator = Validator::make(['rows' => $rows], [
            'rows.*.nama' => ['required', 'string', 'max:150'],
            "rows.*.{$identifierColumn}" => ['required', 'alpha_num', 'max:30', 'distinct',
                Rule::unique('users', 'username'),
                Rule::unique(['siswa' => 'students', 'guru' => 'teachers', 'pegawai' => 'staff'][$kind], $identifierColumn)],
            'rows.*.jenis_kelamin' => in_array($kind, ['siswa', 'guru'], true) ? ['required', 'in:L,P'] : ['nullable', 'in:L,P'],
            'rows.*.jabatan' => ['nullable', 'string', 'max:100'],
            'rows.*.nis' => ['nullable', 'alpha_num', 'max:30', 'distinct', Rule::unique('students', 'nis')],
            'rows.*.tempat_lahir' => ['nullable', 'string', 'max:100'],
            'rows.*.tanggal_lahir' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'rows.*.agama' => ['nullable', Rule::in(self::RELIGIONS)],
            'rows.*.alamat' => ['nullable', 'string', 'max:255'],
            'rows.*.kecamatan' => ['nullable', 'string', 'max:100'],
            'rows.*.kabupaten' => ['nullable', 'string', 'max:100'],
            'rows.*.provinsi' => ['nullable', 'string', 'max:100'],
            'rows.*.wali_kelas' => ['nullable', 'distinct', Rule::in($openHomerooms)],
        ], [
            'rows.*.tanggal_lahir.date_format' => 'Tanggal lahir harus sel tanggal Excel atau berformat 14/05/2009.',
            'rows.*.wali_kelas.in' => 'Wali kelas harus nama kelas di tahun ajaran aktif yang belum punya wali kelas.',
            'rows.*.nis.unique' => 'NIS sudah dipakai siswa lain.',
            "rows.*.{$identifierColumn}.alpha_num" => 'Kolom :attribute hanya boleh angka/huruf. Jika berasal dari sel angka panjang, format kolom sebagai Teks lalu ketik ulang.',
        ], [
            'rows.*.nama' => 'nama', "rows.*.{$identifierColumn}" => Str::upper($identifierColumn),
            'rows.*.jenis_kelamin' => 'jenis kelamin (Laki-laki/Perempuan)', 'rows.*.jabatan' => 'jabatan',
            'rows.*.nis' => 'NIS', 'rows.*.tempat_lahir' => 'tempat lahir', 'rows.*.tanggal_lahir' => 'tanggal lahir',
            'rows.*.agama' => 'agama ('.implode(', ', self::RELIGIONS).')', 'rows.*.alamat' => 'alamat', 'rows.*.kecamatan' => 'kecamatan', 'rows.*.kabupaten' => 'kabupaten/kota', 'rows.*.provinsi' => 'provinsi', 'rows.*.wali_kelas' => 'wali kelas',
        ]);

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
                'school_class_id' => $targetClass,
                'nis' => ($row['nis'] ?? '') ?: null,
                'birth_place' => ($row['tempat_lahir'] ?? '') ?: null,
                'birth_date' => $row['tanggal_lahir'] ?? null,
                'religion' => $row['agama'] ?? null,
                'address' => ($row['alamat'] ?? '') ?: null,
                'district' => ($row['kecamatan'] ?? '') ?: null,
                'regency' => ($row['kabupaten'] ?? '') ?: null,
                'province' => ($row['provinsi'] ?? '') ?: null,
            ]);
            if (($row['wali_kelas'] ?? '') !== '' && $user->teacher) {
                $user->assignRole(Role::WaliKelas->value);
                SchoolClass::whereKey($classes->get($row['wali_kelas']))->update(['homeroom_teacher_id' => $user->teacher->id]);
            }

            return ['nama' => $user->name, 'username' => $user->username, 'sandi_awal' => $password];
        }, $valid));

        $className = $targetClass ? $classes->search($targetClass) : false;
        activity('akun')->causedBy($request->user())->log('Impor '.count($credentials).' akun '.self::LABELS[$kind].($className ? " ke kelas {$className}" : '').($failed ? ', '.count($failed).' baris gagal' : ''));

        $response = $this->download("akun-{$this->slug($kind)}-".now()->format('Ymd-His').'.xlsx', $credentials, failed: $failed);
        // Dibaca dialog impor untuk menampilkan ringkasan tanpa membuka berkas.
        $response->headers->set('X-Import-Saved', (string) count($credentials));
        $response->headers->set('X-Import-Failed', (string) count($failed));
        $response->headers->set('X-Import-Existing', (string) count($existing));

        return $response;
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
     * @param  array<int, array<string, string>>  $rows
     * @param  list<string>  $header
     * @param  array<int, array<string, string>>  $failed  baris impor yang gagal, ditulis di lembar Gagal
     */
    private function download(string $filename, array $rows, array $header = [], array $failed = []): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $writer = SimpleExcelWriter::create($path);
        if ($failed !== []) {
            $writer->nameCurrentSheet('Akun');
        }
        $header = $header ?: array_keys($rows[0] ?? []);
        if ($header !== []) {
            $writer->addHeader($header);
        }
        // Nama dari berkas impor ditulis sebagai teks, bukan rumus.
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_values($row), detectFormulas: false));
        }
        if ($failed !== []) {
            $writer->addNewSheetAndMakeItCurrent('Gagal')->addHeader(['Baris', 'Nama', 'Alasan']);
            foreach ($failed as $row) {
                $writer->addRow(Row::fromValues(array_values($row), detectFormulas: false));
            }
        }
        $writer->close();

        return response()->download($path, $filename, ['Cache-Control' => 'no-store'])->setPrivate()->deleteFileAfterSend();
    }

    /**
     * Sel angka di Excel menghapus nol di depan dan membulatkan angka panjang (NIP 18 digit).
     * NISN selalu 10 digit sehingga bisa dipulihkan; NIP berbentuk float ditolak.
     */
    private function identifier(mixed $value, string $kind): mixed
    {
        return match (true) {
            // Lebih dari 15 digit sudah dibulatkan oleh Excel sehingga tidak bisa dipercaya.
            (is_int($value) && strlen((string) $value) > 15) || is_float($value) => 'format-sel-harus-teks',
            is_int($value) && $kind === 'siswa' => str_pad((string) $value, 10, '0', STR_PAD_LEFT),
            is_int($value) => (string) $value,
            default => $value,
        };
    }

    /** Nama tampilan; kunci 'pegawai' tetap dipakai di route dan peran. */
    private const LABELS = ['siswa' => 'siswa', 'guru' => 'guru', 'pegawai' => 'tenaga kependidikan'];

    private function slug(string $kind): string
    {
        return str_replace(' ', '-', self::LABELS[$kind]);
    }

    public const RELIGIONS = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Khonghucu'];

    /** Jenis kelamin ditulis lengkap di templat; L/P dan huruf besar-kecil apa pun tetap diterima. */
    private const GENDERS = ['L' => 'Laki-laki', 'P' => 'Perempuan'];

    /** "Laki-laki", "laki laki", "L", "pria" menjadi L; "Perempuan", "P", "wanita" menjadi P; selain itu dibiarkan agar gagal. */
    private function gender(mixed $value): mixed
    {
        $key = Str::of((string) $value)->lower()->replaceMatches('/[^a-z]/', '')->toString();

        return match ($key) {
            'l', 'lakilaki', 'pria' => 'L',
            'p', 'perempuan', 'wanita' => 'P',
            default => $value,
        };
    }

    /**
     * Kelas di tahun ajaran aktif yang belum punya wali kelas.
     *
     * @return array<int, string>
     */
    private function openHomerooms(): array
    {
        return SchoolClass::whereIn('academic_year_id', AcademicYear::where('is_active', true)->select('id'))
            ->whereNull('homeroom_teacher_id')->orderBy('name')->pluck('name')->all();
    }

    /**
     * Kolom templat sesuai isian database: [kunci, judul kolom di Excel, wajib, petunjuk, contoh].
     * Judul dibaca ulang tanpa membedakan huruf besar dan spasi, jadi "Tanggal Lahir" = tanggal_lahir.
     *
     * @return non-empty-list<array{key: string, label: string, required: bool, hint: string, example: string}>
     */
    public static function columns(string $kind): array
    {
        $rows = match ($kind) {
            'siswa' => [
                ['nama', 'Nama', true, 'Nama lengkap sesuai ijazah', 'Andi Saputra'],
                ['nisn', 'NISN', true, 'NISN 10 digit, tidak boleh sama. Menjadi username. Ketik dengan tanda petik di depan agar nol tidak hilang', '0071234567'],
                ['nis', 'NIS', false, 'Nomor induk sekolah, tidak boleh sama. Ketik dengan tanda petik di depan', '2024001'],
                ['jenis_kelamin', 'Jenis Kelamin', true, 'Pilih Laki-laki atau Perempuan', 'Laki-laki'],
                ['tempat_lahir', 'Tempat Lahir', false, 'Kota atau kabupaten tempat lahir', 'Masamba'],
                ['tanggal_lahir', 'Tanggal Lahir', false, 'Tanggal yang benar, hari/bulan/tahun', '14/05/2009'],
                ['agama', 'Agama', false, 'Pilih salah satu: '.implode(', ', self::RELIGIONS), 'Islam'],
                ['alamat', 'Alamat', false, 'Jalan, dusun, dan desa/kelurahan', 'Jl. Poros Masamba, Desa Baloli'],
                ['kecamatan', 'Kecamatan', false, 'Kecamatan tempat tinggal; kartu pelajar menampilkan alamat sampai sini', 'Masamba'],
                ['kabupaten', 'Kabupaten/Kota', false, 'Kabupaten atau kota', 'Luwu Utara'],
                ['provinsi', 'Provinsi', false, 'Provinsi', 'Sulawesi Selatan'],
            ],
            'pegawai' => [
                ['nama', 'Nama', true, 'Nama lengkap beserta gelar', 'Siti Aminah, S.E.'],
                ['nip', 'NIP', true, 'NIP atau nomor induk, tidak boleh sama. Menjadi username. Ketik dengan tanda petik di depan', '198703152010012004'],
                ['jabatan', 'Jabatan', false, 'Jabatan di sekolah, kosongkan bila tidak ada', 'Tata usaha'],
            ],
            default => [
                ['nama', 'Nama', true, 'Nama lengkap beserta gelar', 'Drs. Muhammad Arif, M.Pd.'],
                ['nip', 'NIP', true, 'NIP atau NUPTK, tidak boleh sama. Menjadi username. Ketik dengan tanda petik di depan', '197905102005011003'],
                ['jenis_kelamin', 'Jenis Kelamin', true, 'Pilih Laki-laki atau Perempuan', 'Laki-laki'],
                ['jabatan', 'Jabatan', false, 'Jabatan tambahan, kosongkan bila tidak ada', 'Wakasek kurikulum'],
                ['wali_kelas', 'Wali Kelas', false, 'Pilih kelas yang diwalikan, kosongkan bila bukan wali kelas', 'X-1'],
            ],
        };

        return array_values(array_map(fn (array $row) => ['key' => $row[0], 'label' => $row[1], 'required' => $row[2], 'hint' => $row[3], 'example' => $row[4]], $rows));
    }

    /** Tanggal dari sel tanggal Excel, 14/05/2009, 14-05-2009, atau 2009-05-14 menjadi Y-m-d; selain itu dibiarkan agar gagal validasi. */
    private function date(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        // Sel tanggal tanpa format tanggal terbaca sebagai nomor seri Excel (hari sejak 30-12-1899).
        if ((is_int($value) || is_float($value)) && $value >= 1 && $value < 100000) {
            return (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) $value.' days')->format('Y-m-d');
        }
        if (! is_string($value) || $value === '') {
            return $value === '' ? null : $value;
        }
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return $value;
    }
}
