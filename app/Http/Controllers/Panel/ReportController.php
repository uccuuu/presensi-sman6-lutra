<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AttendanceReport;
use App\Support\ClassScope;
use App\Support\ScheduleSheet;
use App\Support\SheetStyle;
use App\Support\TeachingReport;
use App\Support\WorkbookCells;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Rekap jumlah presensi: pratinjau dengan ringkasan di layar dan unduhan Excel (FR-REP-01 s.d. FR-REP-04). */
class ReportController extends Controller
{
    /** Rekap dan laporan (PA-04): ringkasan, pratinjau rekap di layar, dan tombol unduh Excel. */
    public function index(Request $request): InertiaResponse
    {
        abort_unless($request->user()?->hasAnyRole([Role::KepalaSekolah->value, Role::Admin->value]), 403);
        $month = today()->startOfMonth();
        $request->mergeIfMissing([
            'group' => 'guru',
            'from' => $month->toDateString(),
            'to' => today()->toDateString(),
        ]);
        $data = $this->validated($request, preview: true);
        $ready = ! in_array($data['group'], ['kelas', 'sholat'], true) || ($data['school_class_id'] ?? $data['scope'] ?? null);
        $ready = $ready && ($data['group'] !== 'kegiatan' || ($data['activity_id'] ?? null));

        // $people = semua orang yang dihitung; pada beberapa kelas sekaligus layar menampilkan satu baris jumlah per kelas.
        [$title, $headings, $rows, $people] = match (true) {
            ! $ready => [null, [], [], []],
            isset($data['scope']) => $this->perClass($data),
            default => [...array_slice($built = $this->build($data), 0, 3), $built[2]],
        };
        $totalRow = $people ? [...AttendanceReport::total($people), ...(isset($data['scope']) ? ['nisn' => count($people)] : [])] : null;

        $year = $this->year($data);

        return Inertia::render('panel/reports', [
            'filters' => collect($data)->only(['group', 'year', 'school_class_id', 'scope', 'activity_id', 'from', 'to']),
            'title' => $title,
            'headings' => $headings,
            'rows' => array_map(fn (array $row) => array_values($row), array_slice($rows, 0, 100)),
            'totalRow' => $totalRow ? array_values($totalRow) : null,
            'summary' => $totalRow ? $this->summary($people, $totalRow) : null,
            'total' => count($rows),
            'people' => count($people),
            'year' => $year?->id,
            'years' => AcademicYear::where('starts_on', '<=', today()->toDateString())->orWhere('is_active', true)->orderByDesc('starts_on')->get()
                ->map(fn (AcademicYear $item) => ['id' => $item->id, 'name' => $item->name, 'from' => $item->starts_on->toDateString(), 'to' => $item->ends_on->min(today())->toDateString()]),
            'classes' => ClassScope::classes('semua', $year)->map(fn (SchoolClass $class) => $class->only('id', 'name')),
            'activities' => Activity::orderBy('name')->get(['id', 'name']),
            'recapTemplate' => Storage::disk('local')->exists(ScheduleSheet::RECAP),
        ]);
    }

    public function attendance(Request $request): Response
    {
        $data = $this->validated($request);
        if ($data['group'] === 'kbm') {
            $this->authorizeReport($request->user(), null, null);

            return $this->teachingRecap(Carbon::parse($data['from']), Carbon::parse($data['to']));
        }
        // Satu lembar per kelas bila yang diunduh satu jenjang atau semua kelas; kelas tanpa siswa dilewati.
        $sheets = isset($data['scope'])
            ? $this->classSheets($data)->filter(fn (array $sheet) => $sheet[1][2] !== [])->values()->all()
            : [['Rekap', $this->build($data)]];
        if ($sheets === []) {
            return $this->failure('Belum ada siswa aktif di kelas yang dipilih.');
        }
        [$from, $to] = [Carbon::parse($data['from']), Carbon::parse($data['to'])];
        $title = isset($data['scope']) ? $this->scopeTitle($data) : $sheets[0][1][0];
        $filename = Str::slug("{$title} {$from->toDateString()} {$to->toDateString()}");

        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);
        $index = 0;
        foreach ($sheets as [$name, [$sheetTitle, $headings, $rows]]) {
            ($index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent())->setName($name);
            $keys = array_keys($rows[0] ?? []);
            // Isi sel selalu teks atau angka, tidak pernah rumus: nama bisa berawalan "=".
            SheetStyle::table($writer, $options, $index, Str::upper($sheetTitle).' - '.SheetStyle::SCHOOL,
                'Periode '.$from->format('d/m/Y').' s.d. '.$to->format('d/m/Y').', diunduh '.now()->format('d/m/Y H:i').' WITA',
                array_map(Str::upper(...), $headings), $rows, $rows ? AttendanceReport::total($rows) : null,
                left: array_keys(array_intersect($keys, ['nama'])),
                widths: array_map(fn (string $key) => ['no' => 6, 'nama' => 34, 'nip' => 22, 'nisn' => 14][$key] ?? 12, $keys));
            $index++;
        }
        $writer->close();

        return $this->xlsx($path, $filename);
    }

    /**
     * Rekap KBM diunduh di berkas Waka sekolah sendiri: sheet R-HD diisi masa KBM, bulan, tahun, dan T/S/I/A tiap guru;
     * persentase, peringkat, dan grafik dihitung rumus berkas itu saat dibuka.
     */
    private function teachingRecap(Carbon $from, Carbon $to): Response
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(ScheduleSheet::RECAP)) {
            return $this->failure('Cetakan rekap KBM belum ada. Impor file jadwal dari Waka (yang memuat sheet R-HD) di Jadwal pelajaran dulu.');
        }
        $end = $to->min(today());
        $template = $disk->path(ScheduleSheet::recapFor($end));
        $teachers = Teacher::with('user')->whereNotNull('code')->get();
        $counts = TeachingReport::counts($teachers, $from, $to);
        $byCode = $teachers->keyBy('code');
        $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $cells = ['I2' => TeachingReport::weeks($from, $to), 'H3' => $months[$from->month], 'M3' => $months[$end->month], 'R3' => $end->year];
        foreach (ScheduleSheet::read($template)['teachers'] as $code => $row) {
            $count = ($teacher = $byCode->get($code)) ? $counts[$teacher->id] : null;
            $line = $row['row'] + 1; // R-HD baris n mengambil nama dari DESIGN baris n-1
            foreach (['J' => 'terlambat', 'K' => 'sakit', 'L' => 'izin_dinas', 'M' => 'alpa'] as $column => $key) {
                $cells["{$column}{$line}"] = $count[$key] ?? null;
            }
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            WorkbookCells::fill($template, $path, [ScheduleSheet::RECAP_SHEET => $cells]);
        } catch (RuntimeException $error) {
            report($error);

            return $this->failure('Cetakan rekap KBM tidak bisa dibaca. Impor ulang file jadwal dari Waka di Jadwal pelajaran.');
        }

        return $this->xlsx($path, Str::slug("rekap kehadiran guru kbm {$from->toDateString()} {$end->toDateString()}"));
    }

    /**
     * Tiga angka yang paling dicari pimpinan: tingkat kehadiran keseluruhan, jumlah ketidakhadiran tanpa
     * keterangan, dan berapa orang di bawah batas kehadiran.
     *
     * @param  array<int, array<string, int|float|string|null>>  $rows
     * @param  array<string, int|float|string|null>  $total
     * @return list<array{label: string, value: string, tone: string}>
     */
    private function summary(array $rows, array $total): array
    {
        $percentKey = array_key_exists('persen_sholat', $total) ? 'persen_sholat' : 'persen_hadir';
        $missedKey = array_key_exists('tidak_sholat', $total) ? 'tidak_sholat' : 'alpa';
        // Orang tanpa data (mis. belum ada hari sekolah) tidak dihitung di bawah batas.
        $measured = array_filter($rows, fn (array $row) => $row[$percentKey] !== null);
        $below = count(array_filter($measured, fn (array $row) => (float) $row[$percentKey] < AttendanceReport::THRESHOLD));
        $threshold = (int) AttendanceReport::THRESHOLD;

        return [
            ['label' => $percentKey === 'persen_sholat' ? 'Tingkat sholat' : 'Tingkat kehadiran', 'value' => $total[$percentKey] === null ? '-' : str_replace('.', ',', (string) $total[$percentKey]).'%', 'tone' => $total[$percentKey] !== null && (float) $total[$percentKey] < AttendanceReport::THRESHOLD ? 'warning' : 'good'],
            ['label' => $missedKey === 'tidak_sholat' ? 'Total tidak sholat' : 'Total alpa', 'value' => (string) $total[$missedKey], 'tone' => $total[$missedKey] > 0 ? 'warning' : 'good'],
            ['label' => "Di bawah {$threshold}% (dari ".count($measured).' orang)', 'value' => (string) $below, 'tone' => $below > 0 ? 'warning' : 'good'],
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $preview = false): array
    {
        // Rentang paling lama satu tahun; tanggal awal divalidasi dulu karena dipakai menghitung batasnya.
        $from = $request->validate(['from' => ['required', 'date']])['from'];

        return $request->validate([
            'group' => ['required', 'in:guru,pegawai,kbm,kelas,sholat,kegiatan'],
            'school_class_id' => ['nullable', 'integer', 'exists:school_classes,id'],
            'year' => ['nullable', 'integer', 'exists:academic_years,id'],
            // Beberapa kelas sekaligus: "semua" atau "jenjang-10".
            'scope' => ['nullable', Rule::prohibitedIf(! in_array($request->input('group'), ['kelas', 'sholat'], true)), 'prohibits:school_class_id', ClassScope::MANY,
                ...($preview ? [] : [Rule::requiredIf(in_array($request->input('group'), ['kelas', 'sholat'], true) && ! $request->filled('school_class_id'))])],
            'activity_id' => [$preview ? 'nullable' : 'required_if:group,kegiatan', 'nullable', 'integer', 'exists:activities,id'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:'.Carbon::parse($from)->addYear()->toDateString()],
        ]);
    }

    /**
     * Rekap tiap kelas dalam cakupan, sebagai pasangan nama lembar dan isi rekap.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, array{string, array{0: string, 1: list<string>, 2: list<array<string, int|float|string|null>>, 3: Carbon, 4: Carbon}}>
     */
    private function classSheets(array $data): Collection
    {
        $this->authorizeReport(request()->user(), null, null);

        return ClassScope::classes($data['scope'], $this->year($data))->map(fn (SchoolClass $class) => [ClassScope::sheetName($class), $this->build([...$data, 'school_class_id' => $class->id])]);
    }

    /** @param  array<string, mixed>  $data */
    private function scopeTitle(array $data): string
    {
        return ($data['group'] === 'sholat' ? 'Rekap Sholat Siswa ' : 'Rekap Presensi Siswa ').ClassScope::label($data['scope'])
            .(($year = $this->year($data)) && ! $year->is_active ? " ({$year->name})" : '');
    }

    /**
     * Tahun ajaran yang dilaporkan: pilihan di halaman, tahun kelasnya, atau tahun aktif.
     *
     * @param  array<string, mixed>  $data
     */
    private function year(array $data): ?AcademicYear
    {
        return match (true) {
            isset($data['school_class_id']) => SchoolClass::find((int) $data['school_class_id'])?->academicYear,
            isset($data['year']) => AcademicYear::find((int) $data['year']),
            default => AcademicYear::active(),
        };
    }

    /**
     * Pratinjau beberapa kelas: satu baris jumlah per kelas, dan semua siswanya untuk baris Jumlah.
     *
     * @param  array<string, mixed>  $data
     * @return array{string, list<string>, list<array<string, int|float|string|null>>, list<array<string, int|float|string|null>>}
     */
    private function perClass(array $data): array
    {
        $rows = $people = $headings = [];
        foreach ($this->classSheets($data) as [$name, [, $headings, $students]]) {
            if ($students !== []) {
                $rows[] = [...AttendanceReport::total($students), 'no' => count($rows) + 1, 'nama' => $name, 'nisn' => count($students)];
                array_push($people, ...$students);
            }
        }

        return [$this->scopeTitle($data), $headings ? ['No', 'Kelas', 'Siswa', ...array_slice($headings, 3)] : [], $rows, $people];
    }

    /**
     * Judul, judul kolom, dan baris rekap. Pemeriksaan hak akses ikut di sini agar pratinjau dan unduhan sama.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: list<string>, 2: list<array<string, int|float|string|null>>, 3: Carbon, 4: Carbon}
     */
    private function build(array $data): array
    {
        $class = in_array($data['group'], ['kelas', 'sholat'], true) ? SchoolClass::whereKey($data['school_class_id'])->firstOrFail() : null;
        $activity = $data['group'] === 'kegiatan' ? Activity::whereKey($data['activity_id'])->firstOrFail() : null;
        $this->authorizeReport(request()->user(), $class, $activity);

        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);
        $students = $class?->membersDuring($from, $to) ?? new EloquentCollection;
        // Rekap tahun ajaran yang sudah lewat diberi nama tahunnya.
        $className = $class?->name.($class && ! $class->academicYear?->is_active ? " ({$class->academicYear?->name})" : '');

        [$subject, $identifier, $columns, $rows] = match ($data['group']) {
            'guru' => ['Presensi Guru', 'nip', AttendanceReport::STAFF, AttendanceReport::rows($this->byRole(Role::Guru, $from, $to), $from, $to, 'nip')],
            'pegawai' => ['Presensi Tenaga Kependidikan', 'nip', AttendanceReport::STAFF, AttendanceReport::rows($this->byRole(Role::Pegawai, $from, $to), $from, $to, 'nip')],
            'kbm' => ['Kehadiran Guru dalam KBM', 'kode', TeachingReport::COLUMNS, TeachingReport::rows(
                Teacher::with('user', 'schedules:id,teacher_id')->where(fn ($q) => $q->has('schedules')->orHas('pastSchedules'))
                    ->orderByRaw('code is null')->orderBy('code')->get(),
                $from, $to,
            )],
            'kelas' => ["Presensi Siswa Kelas {$className}", 'nisn', AttendanceReport::STUDENT, AttendanceReport::rows($students, $from, $to, 'nisn')],
            'sholat' => ["Sholat Siswa Kelas {$className}", 'nisn', AttendanceReport::PRAYER, AttendanceReport::prayerRows($students, $from, $to)],
            default => ["Kegiatan {$activity?->name}", 'nisn', AttendanceReport::ACTIVITY, AttendanceReport::activityRows(
                $activity ?? abort(404),
                User::whereHas('student.activities', fn ($q) => $q->whereKey($activity->id))
                    ->where(fn ($q) => $q->whereRelation('student', 'status', 'aktif')->orWhere(fn ($q) => $q->activeDuring($from, $to)))
                    ->with('student')->orderBy('name')->get(),
                $from, $to,
            )],
        };

        $labels = $data['group'] === 'kbm' ? [...AttendanceReport::LABELS, ...TeachingReport::LABELS] : AttendanceReport::LABELS;
        $headings = array_map(fn (string $key) => $labels[$key] ?? $key, ['no', 'nama', $identifier, ...$columns]);

        return ["Rekap {$subject}", $headings, array_values($rows), $from, $to];
    }

    /** Kepala sekolah dan admin: semua rekap. Wali kelas: kelas perwaliannya (rekap rapor). Pembina: kegiatannya. */
    private function authorizeReport(?User $user, ?SchoolClass $class, ?Activity $activity): void
    {
        abort_unless($user !== null, 403);
        if ($user->hasAnyRole([Role::KepalaSekolah->value, Role::Admin->value])) {
            return;
        }

        if ($activity !== null) {
            abort_unless($activity->coach_id === $user->id, 403);

            return;
        }

        abort_unless(
            $class !== null && $user->hasRole(Role::WaliKelas->value)
                && $class->homeroom_teacher_id !== null && $class->homeroom_teacher_id === $user->teacher?->id,
            403,
        );
    }

    /** @return Collection<int, User> */
    private function byRole(Role $role, Carbon $from, Carbon $to): Collection
    {
        return User::role($role->value)->where(fn ($q) => $q->where('is_active', true)->orWhere(fn ($q) => $q->activeDuring($from, $to)))->orderBy('name')->get();
    }
}
