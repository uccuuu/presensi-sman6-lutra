<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\AttendanceReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use OpenSpout\Common\Entity\Row;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/** Unduh rekap presensi harian sebagai PDF berkop atau Excel (FR-REP-01 s.d. FR-REP-04). */
class ReportController extends Controller
{
    /** Rekap dan laporan (PA-04): pratinjau rekap di layar dengan tombol unduh PDF dan Excel. */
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

        return Inertia::render('panel/reports', [
            'filters' => collect($data)->only(['group', 'school_class_id', 'activity_id', 'from', 'to']),
            'title' => $title,
            'headings' => $headings,
            'rows' => array_map(fn (array $row) => array_values($row), array_slice($rows, 0, 100)),
            'total' => count($rows),
            'classes' => SchoolClass::whereHas('academicYear', fn ($q) => $q->where('is_active', true))->orderBy('grade')->orderBy('name')->get(['id', 'name']),
            'activities' => Activity::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function attendance(Request $request): Response
    {
        $data = $this->validated($request);
        [$title, $headings, $rows, $from, $to] = $this->build($data, $request->user());
        $filename = Str::slug("{$title} {$from->toDateString()} {$to->toDateString()}");

        if ($data['format'] === 'xlsx') {
            $path = tempnam(sys_get_temp_dir(), 'rekap').'.xlsx';
            $writer = SimpleExcelWriter::create($path)->noHeaderRow();
            // Nama bisa diubah pemiliknya sendiri: teks berawalan "=" tidak boleh menjadi rumus di Excel kepala sekolah.
            foreach ([$headings, ...$rows] as $row) {
                $writer->addRow(Row::fromValues(array_values($row), detectFormulas: false));
            }
            $writer->close();

            return response()->download($path, "{$filename}.xlsx")->deleteFileAfterSend();
        }

        $logoPath = public_path('images/logo-sekolah.png');
        $principal = User::role(Role::KepalaSekolah->value)->where('is_active', true)->with('teacher')->first();

        return Pdf::loadView('reports.attendance', [
            'title' => $title,
            'period' => $from->translatedFormat('j F Y').' s.d. '.$to->translatedFormat('j F Y'),
            'headings' => $headings,
            'rows' => $rows,
            'logo' => is_file($logoPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath)) : null,
            'principal' => $principal ? ['name' => $principal->name, 'nip' => $principal->teacher->nip ?? ''] : null,
            'printedOn' => now()->translatedFormat('j F Y'),
        ])->setPaper('a4', 'landscape')->download("{$filename}.pdf");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $preview = false): array
    {
        return $request->validate([
            'group' => ['required', 'in:guru,pegawai,kelas,sholat,kegiatan'],
            'school_class_id' => [$preview ? 'nullable' : 'required_if:group,kelas,sholat', 'nullable', 'integer', 'exists:school_classes,id'],
            'activity_id' => [$preview ? 'nullable' : 'required_if:group,kegiatan', 'nullable', 'integer', 'exists:activities,id'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:'.Carbon::parse($request->string('from'))->addYear()->toDateString()],
            'format' => [$preview ? 'nullable' : 'required', 'in:pdf,xlsx'],
        ]);
    }

    /**
     * Judul, judul kolom, dan baris rekap. Pemeriksaan hak akses ikut di sini agar pratinjau dan unduhan sama.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: list<string>, 2: list<array<int|string, mixed>>, 3: Carbon, 4: Carbon}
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
            'guru' => ['Presensi Guru', 'nip', AttendanceReport::DAILY, AttendanceReport::rows($this->byRole(Role::Guru), $from, $to, 'nip')],
            'pegawai' => ['Presensi Tenaga Kependidikan', 'nip', AttendanceReport::DAILY, AttendanceReport::rows($this->byRole(Role::Pegawai), $from, $to, 'nip')],
            'kelas' => ["Presensi Siswa Kelas {$class?->name}", 'nisn', AttendanceReport::DAILY, AttendanceReport::rows($classStudents(), $from, $to, 'nisn')],
            'sholat' => ["Sholat Siswa Kelas {$class?->name}", 'nisn', AttendanceReport::PRAYER, AttendanceReport::prayerRows($classStudents(), $from, $to)],
            default => ["Kegiatan {$activity?->name}", 'nisn', AttendanceReport::ACTIVITY, AttendanceReport::activityRows(
                $activity ?? abort(404),
                User::whereHas('student', fn ($q) => $q->where('status', 'aktif')->whereHas('activities', fn ($a) => $a->whereKey($activity->id)))
                    ->with('student')->orderBy('name')->get(),
                $from, $to,
            )],
        };

        $headings = array_map(
            fn (string $key) => in_array($key, ['nip', 'nisn'], true) ? Str::upper($key) : Str::ucfirst(str_replace('_', ' ', $key)),
            ['no', 'nama', $identifier, ...$columns],
        );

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
