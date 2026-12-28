<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\AttendanceReport;
use App\Support\SheetStyle;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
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
        $ready = ! in_array($data['group'], ['kelas', 'sholat'], true) || ($data['school_class_id'] ?? null);
        $ready = $ready && ($data['group'] !== 'kegiatan' || ($data['activity_id'] ?? null));

        [$title, $headings, $rows] = $ready ? $this->build($data) : [null, [], []];
        $totalRow = $rows ? AttendanceReport::total($rows) : null;

        return Inertia::render('panel/reports', [
            'filters' => collect($data)->only(['group', 'school_class_id', 'activity_id', 'from', 'to']),
            'title' => $title,
            'headings' => $headings,
            'rows' => array_map(fn (array $row) => array_values($row), array_slice($rows, 0, 100)),
            'totalRow' => $totalRow ? array_values($totalRow) : null,
            'summary' => $totalRow ? $this->summary($rows, $totalRow) : null,
            'total' => count($rows),
            'classes' => SchoolClass::inActiveYear()->orderBy('grade')->orderBy('name')->get(['id', 'name']),
            'activities' => Activity::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function attendance(Request $request): Response
    {
        $data = $this->validated($request);
        [$title, $headings, $rows, $from, $to] = $this->build($data, $request->user());
        $filename = Str::slug("{$title} {$from->toDateString()} {$to->toDateString()}");

        $path = tempnam(sys_get_temp_dir(), 'rekap').'.xlsx';
        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Rekap');
        $keys = array_keys($rows[0] ?? []);
        // Isi sel selalu teks atau angka, tidak pernah rumus: nama bisa berawalan "=".
        SheetStyle::table($writer, $options, 0, Str::upper($title).' - '.SheetStyle::SCHOOL,
            'Periode '.$from->format('d/m/Y').' s.d. '.$to->format('d/m/Y').', diunduh '.now()->format('d/m/Y H:i').' WITA',
            array_map(Str::upper(...), $headings), $rows, $rows ? AttendanceReport::total($rows) : null,
            left: array_keys(array_intersect($keys, ['nama'])),
            widths: array_map(fn (string $key) => ['no' => 6, 'nama' => 34, 'nip' => 22, 'nisn' => 14][$key] ?? 12, $keys));
        $writer->close();

        return response()->download($path, "{$filename}.xlsx")->deleteFileAfterSend();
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
            'group' => ['required', 'in:guru,pegawai,kelas,sholat,kegiatan'],
            'school_class_id' => [$preview ? 'nullable' : 'required_if:group,kelas,sholat', 'nullable', 'integer', 'exists:school_classes,id'],
            'activity_id' => [$preview ? 'nullable' : 'required_if:group,kegiatan', 'nullable', 'integer', 'exists:activities,id'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:'.Carbon::parse($from)->addYear()->toDateString()],
            'format' => ['nullable', 'in:xlsx'],
        ]);
    }

    /**
     * Judul, judul kolom, dan baris rekap. Pemeriksaan hak akses ikut di sini agar pratinjau dan unduhan sama.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: list<string>, 2: list<array<string, int|float|string|null>>, 3: Carbon, 4: Carbon}
     */
    private function build(array $data, ?User $user = null): array
    {
        $class = in_array($data['group'], ['kelas', 'sholat'], true) ? SchoolClass::whereKey($data['school_class_id'])->firstOrFail() : null;
        $activity = $data['group'] === 'kegiatan' ? Activity::whereKey($data['activity_id'])->firstOrFail() : null;
        $this->authorizeReport($user ?? request()->user(), $class, $activity);

        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);
        $classStudents = fn () => User::whereHas('student', fn ($q) => $q->where('school_class_id', $class?->id)->where('status', 'aktif'))
            ->with('student')->orderBy('name')->get();

        [$subject, $identifier, $columns, $rows] = match ($data['group']) {
            'guru' => ['Presensi Guru', 'nip', AttendanceReport::STAFF, AttendanceReport::rows($this->byRole(Role::Guru), $from, $to, 'nip')],
            'pegawai' => ['Presensi Tenaga Kependidikan', 'nip', AttendanceReport::STAFF, AttendanceReport::rows($this->byRole(Role::Pegawai), $from, $to, 'nip')],
            'kelas' => ["Presensi Siswa Kelas {$class?->name}", 'nisn', AttendanceReport::STUDENT, AttendanceReport::rows($classStudents(), $from, $to, 'nisn')],
            'sholat' => ["Sholat Siswa Kelas {$class?->name}", 'nisn', AttendanceReport::PRAYER, AttendanceReport::prayerRows($classStudents(), $from, $to)],
            default => ["Kegiatan {$activity?->name}", 'nisn', AttendanceReport::ACTIVITY, AttendanceReport::activityRows(
                $activity ?? abort(404),
                User::whereHas('student', fn ($q) => $q->where('status', 'aktif')->whereHas('activities', fn ($a) => $a->whereKey($activity->id)))
                    ->with('student')->orderBy('name')->get(),
                $from, $to,
            )],
        };

        $headings = array_map(fn (string $key) => AttendanceReport::LABELS[$key], ['no', 'nama', $identifier, ...$columns]);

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
    private function byRole(Role $role): Collection
    {
        return User::role($role->value)->where('is_active', true)->orderBy('name')->get();
    }
}
