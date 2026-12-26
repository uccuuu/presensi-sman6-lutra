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

        return Inertia::render('panel/import', [
            'kind' => $kind,
            'columns' => $this->columns($kind),
            'maxRows' => self::MAX_ROWS,
            'csrf' => csrf_token(),
        ]);
    }

    public function template(string $kind): BinaryFileResponse
    {
        Gate::authorize('manage-accounts');

        return $this->download("templat-{$kind}.xlsx", [], $this->columns($kind));
    }

    public function store(Request $request, string $kind, CreatePerson $createPerson): RedirectResponse|BinaryFileResponse
    {
        Gate::authorize('manage-accounts');
        $role = ['guru' => Role::Guru, 'pegawai' => Role::Pegawai, 'siswa' => Role::Siswa][$kind];

        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:xlsx,csv,txt']]);
        $file = $request->file('file');
        $type = $file?->getClientOriginalExtension() === 'xlsx' ? 'xlsx' : 'csv';
        $identifierColumn = $kind === 'siswa' ? 'nisn' : 'nip';

        $rows = SimpleExcelReader::create((string) $file?->getRealPath(), $type)
            ->formatHeadersUsing(fn (string $header) => Str::of($header)->trim()->lower()->replace(' ', '_')->toString())
            ->take(self::MAX_ROWS + 1)
            ->getRows()
            ->map(fn (array $row) => array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row))
            ->map(fn (array $row) => [...$row, $identifierColumn => $this->identifier($row[$identifierColumn] ?? null, $kind)])
            ->values()
            ->all();

        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Berkas harus berisi 1 sampai '.self::MAX_ROWS.' baris data.']);
        }

        $classes = AcademicYear::where('is_active', true)->first()?->hasMany(SchoolClass::class)->pluck('id', 'name') ?? collect();

        $validator = Validator::make(['rows' => $rows], [
            'rows.*.nama' => ['required', 'string', 'max:150'],
            "rows.*.{$identifierColumn}" => ['required', 'alpha_num', 'max:30', 'distinct',
                Rule::unique('users', 'username'),
                Rule::unique(['siswa' => 'students', 'guru' => 'teachers', 'pegawai' => 'staff'][$kind], $identifierColumn)],
            'rows.*.jenis_kelamin' => $kind === 'siswa' ? ['required', 'in:L,P'] : ['nullable', 'in:L,P'],
            'rows.*.kelas' => ['nullable', Rule::in($classes->keys()->all())],
            'rows.*.jabatan' => ['nullable', 'string', 'max:100'],
        ], [
            "rows.*.{$identifierColumn}.alpha_num" => 'Kolom :attribute hanya boleh angka/huruf. Jika berasal dari sel angka panjang, format kolom sebagai Teks lalu ketik ulang.',
        ], [
            'rows.*.nama' => 'nama', "rows.*.{$identifierColumn}" => Str::upper($identifierColumn),
            'rows.*.jenis_kelamin' => 'jenis kelamin (L/P)', 'rows.*.jabatan' => 'jabatan',
            'rows.*.kelas' => 'kelas (harus kelas di tahun ajaran aktif)',
        ]);

        if ($validator->fails()) {
            // Nomor baris mengikuti Excel: baris 1 adalah judul kolom.
            $messages = collect($validator->errors()->messages())
                ->map(fn ($errors, $key) => 'Baris '.((int) explode('.', $key)[1] + 2).': '.$errors[0])
                ->take(20)->values()->implode("\n");

            return back()->withErrors(['file' => $messages]);
        }

        $credentials = DB::transaction(fn () => array_map(function (array $row) use ($role, $createPerson, $identifierColumn, $classes) {
            [$user, $password] = $createPerson($role, [
                'name' => $row['nama'],
                'identifier' => (string) $row[$identifierColumn],
                'gender' => ($row['jenis_kelamin'] ?? '') ?: null,
                'position' => ($row['jabatan'] ?? '') ?: null,
                'school_class_id' => $classes->get($row['kelas'] ?? ''),
            ]);

            return ['nama' => $user->name, 'username' => $user->username, 'sandi_awal' => $password];
        }, $rows));

        activity('akun')->causedBy($request->user())->log('Impor '.count($credentials)." akun {$kind}");

        return $this->download("akun-{$kind}-".now()->format('Ymd-His').'.xlsx', $credentials);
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

    /** @return list<string> */
    private function columns(string $kind): array
    {
        return match ($kind) {
            'siswa' => ['nama', 'nisn', 'jenis_kelamin', 'kelas'],
            'pegawai' => ['nama', 'nip', 'jabatan'],
            default => ['nama', 'nip', 'jenis_kelamin'],
        };
    }
}
