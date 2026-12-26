<?php

namespace App\Http\Controllers\Panel;

use App\Actions\CreatePerson;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor massal dari Excel/CSV (FR-DATA-01). Semua baris divalidasi dulu;
 * satu baris salah membatalkan seluruh impor. Hasilnya berkas berisi
 * username dan sandi awal, diunduh sekali dan tidak disimpan di server.
 */
class PeopleImportController extends Controller
{
    private const MAX_ROWS = 1500;

    /** Halaman impor (PA-09). Berkas dikirim dengan formulir biasa agar hasilnya bisa langsung terunduh. */
    public function index(Request $request): Response
    {
        Gate::authorize('manage-accounts');
        $kind = in_array($request->query('jenis'), ['guru', 'pegawai', 'siswa'], true) ? $request->query('jenis') : 'siswa';

        $classes = SchoolClass::whereHas('academicYear', fn ($year) => $year->where('is_active', true))
            ->orderBy('grade')->orderBy('name')->get(['id', 'name']);

        return Inertia::render('panel/import', [
            'kind' => $kind,
            // Siswa diimpor per kelas: kelas dipilih di halaman (atau dari tab Kelas), tidak ditulis di Excel.
            'classes' => $classes,
            'classId' => $classes->firstWhere('id', $request->integer('kelas'))?->id,
            'columns' => $this->columns($kind),
            'maxRows' => self::MAX_ROWS,
            'csrf' => csrf_token(),
        ]);
    }

    public function template(string $kind): BinaryFileResponse
    {
        Gate::authorize('manage-accounts');

        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $columns = $this->columns($kind);
        $writer = SimpleExcelWriter::create($path)->nameCurrentSheet('Data');
        $writer->addHeader(array_column($columns, 'label'));
        // Lembar kedua menjelaskan isi tiap kolom; hanya lembar pertama yang dibaca saat impor.
        $writer->addNewSheetAndMakeItCurrent('Petunjuk')->addHeader(['Kolom', 'Wajib', 'Isi']);
        foreach ($columns as $column) {
            $writer->addRow(Row::fromValues([$column['label'], $column['required'] ? 'Ya' : 'Tidak', $column['hint']], detectFormulas: false));
        }
        $writer->close();

        return response()->download($path, "templat-{$this->slug($kind)}.xlsx", ['Cache-Control' => 'no-store'])->setPrivate()->deleteFileAfterSend();
    }

    public function store(Request $request, string $kind, CreatePerson $createPerson): RedirectResponse|BinaryFileResponse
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
            ->formatHeadersUsing(fn (string $header) => Str::of($header)->trim()->lower()->replace(' ', '_')->toString())
            ->take(self::MAX_ROWS + 1)
            ->getRows()
            ->map(fn (array $row) => array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row))
            ->map(fn (array $row) => [...$row, $identifierColumn => $this->identifier($row[$identifierColumn] ?? null, $kind)])
            ->map(fn (array $row) => $kind === 'siswa' ? [...$row,
                'nis' => $this->identifier($row['nis'] ?? null, 'nis'),
                'tanggal_lahir' => $this->date($row['tanggal_lahir'] ?? null),
                'agama' => ($row['agama'] ?? '') === '' ? null : Str::ucfirst(Str::lower((string) $row['agama'])),
            ] : $row)
            ->values()
            ->all();

        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Berkas harus berisi 1 sampai '.self::MAX_ROWS.' baris data.']);
        }

        $activeClasses = AcademicYear::where('is_active', true)->first()?->hasMany(SchoolClass::class)->get() ?? collect();
        $classes = $activeClasses->pluck('id', 'name');
        // Satu kelas satu wali kelas: hanya kelas yang belum punya wali yang bisa diisi lewat impor.
        $openHomerooms = $activeClasses->whereNull('homeroom_teacher_id')->pluck('name')->all();

        $validator = Validator::make(['rows' => $rows], [
            'rows.*.nama' => ['required', 'string', 'max:150'],
            "rows.*.{$identifierColumn}" => ['required', 'alpha_num', 'max:30', 'distinct',
                Rule::unique('users', 'username'),
                Rule::unique(['siswa' => 'students', 'guru' => 'teachers', 'pegawai' => 'staff'][$kind], $identifierColumn)],
            'rows.*.jenis_kelamin' => $kind === 'siswa' ? ['required', 'in:L,P'] : ['nullable', 'in:L,P'],
            'rows.*.jabatan' => ['nullable', 'string', 'max:100'],
            'rows.*.nis' => ['nullable', 'alpha_num', 'max:30', 'distinct'],
            'rows.*.tempat_lahir' => ['nullable', 'string', 'max:100'],
            'rows.*.tanggal_lahir' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'rows.*.agama' => ['nullable', Rule::in(self::RELIGIONS)],
            'rows.*.alamat' => ['nullable', 'string', 'max:255'],
            'rows.*.wali_kelas' => ['nullable', 'distinct', Rule::in($openHomerooms)],
        ], [
            'rows.*.tanggal_lahir.date_format' => 'Tanggal lahir harus sel tanggal Excel atau berformat 14/05/2009.',
            'rows.*.wali_kelas.in' => 'Wali kelas harus nama kelas di tahun ajaran aktif yang belum punya wali kelas.',
            "rows.*.{$identifierColumn}.alpha_num" => 'Kolom :attribute hanya boleh angka/huruf. Jika berasal dari sel angka panjang, format kolom sebagai Teks lalu ketik ulang.',
        ], [
            'rows.*.nama' => 'nama', "rows.*.{$identifierColumn}" => Str::upper($identifierColumn),
            'rows.*.jenis_kelamin' => 'jenis kelamin (L/P)', 'rows.*.jabatan' => 'jabatan',
            'rows.*.nis' => 'NIS', 'rows.*.tempat_lahir' => 'tempat lahir', 'rows.*.tanggal_lahir' => 'tanggal lahir',
            'rows.*.agama' => 'agama ('.implode(', ', self::RELIGIONS).')', 'rows.*.alamat' => 'alamat', 'rows.*.wali_kelas' => 'wali kelas',
        ]);

        if ($validator->fails()) {
            // Nomor baris mengikuti Excel: baris 1 adalah judul kolom.
            $messages = collect($validator->errors()->messages())
                ->map(fn ($errors, $key) => 'Baris '.((int) explode('.', $key)[1] + 2).': '.$errors[0])
                ->take(20)->values()->implode("\n");

            return back()->withErrors(['file' => $messages]);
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
            ]);
            if (($row['wali_kelas'] ?? '') !== '' && $user->teacher) {
                $user->assignRole(Role::WaliKelas->value);
                SchoolClass::whereKey($classes->get($row['wali_kelas']))->update(['homeroom_teacher_id' => $user->teacher->id]);
            }

            return ['nama' => $user->name, 'username' => $user->username, 'sandi_awal' => $password];
        }, $rows));

        $className = $targetClass ? $classes->search($targetClass) : false;
        activity('akun')->causedBy($request->user())->log('Impor '.count($credentials).' akun '.self::LABELS[$kind].($className ? " ke kelas {$className}" : ''));

        return $this->download("akun-{$this->slug($kind)}-".now()->format('Ymd-His').'.xlsx', $credentials);
    }

    /**
     * Berkas sementara dihapus setelah terkirim.
     *
     * @param  array<int, array<string, string>>  $rows
     * @param  list<string>  $header
     */
    private function download(string $filename, array $rows, array $header = []): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $writer = SimpleExcelWriter::create($path);
        $header = $header ?: array_keys($rows[0] ?? []);
        if ($header !== []) {
            $writer->addHeader($header);
        }
        // Nama dari berkas impor ditulis sebagai teks, bukan rumus.
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_values($row), detectFormulas: false));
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

    /**
     * Kolom templat sesuai isian database: [kunci, judul kolom di Excel, wajib, petunjuk].
     * Judul dibaca ulang tanpa membedakan huruf besar dan spasi, jadi "Tanggal Lahir" = tanggal_lahir.
     *
     * @return array<int, array{key: string, label: string, required: bool, hint: string}>
     */
    private function columns(string $kind): array
    {
        $rows = match ($kind) {
            'siswa' => [
                ['nama', 'Nama', true, 'Nama lengkap sesuai ijazah'],
                ['nisn', 'NISN', true, 'NISN 10 digit, format sel Teks. Menjadi username'],
                ['nis', 'NIS', false, 'Nomor induk sekolah, format sel Teks'],
                ['jenis_kelamin', 'Jenis Kelamin', true, 'L atau P'],
                ['tempat_lahir', 'Tempat Lahir', false, 'Mis. Masamba'],
                ['tanggal_lahir', 'Tanggal Lahir', false, 'Sel tanggal Excel atau 14/05/2009'],
                ['agama', 'Agama', false, implode(', ', self::RELIGIONS)],
                ['alamat', 'Alamat', false, 'Alamat tempat tinggal, untuk kartu pelajar'],
            ],
            'pegawai' => [
                ['nama', 'Nama', true, 'Nama lengkap beserta gelar'],
                ['nip', 'NIP', true, 'NIP atau nomor induk, format sel Teks. Menjadi username'],
                ['jabatan', 'Jabatan', false, 'Mis. Tata usaha, Operator sekolah'],
            ],
            default => [
                ['nama', 'Nama', true, 'Nama lengkap beserta gelar'],
                ['nip', 'NIP', true, 'NIP atau NUPTK, format sel Teks. Menjadi username'],
                ['jenis_kelamin', 'Jenis Kelamin', false, 'L atau P'],
                ['wali_kelas', 'Wali Kelas', false, 'Nama kelas yang diwalikan, persis seperti di sistem. Kosongkan bila bukan wali kelas'],
            ],
        };

        return array_map(fn (array $row) => ['key' => $row[0], 'label' => $row[1], 'required' => $row[2], 'hint' => $row[3]], $rows);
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
