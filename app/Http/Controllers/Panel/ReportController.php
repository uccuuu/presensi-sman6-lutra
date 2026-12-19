<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\AttendanceReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\Response;

/** Unduh rekap presensi harian sebagai PDF berkop atau Excel (FR-REP-01 s.d. FR-REP-04). */
class ReportController extends Controller
{
    private const HEADINGS = [
        'no' => 'No', 'nama' => 'Nama', 'hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'cepat_pulang' => 'Cepat pulang',
        'izin' => 'Izin', 'sakit' => 'Sakit', 'dinas_luar' => 'Dinas luar', 'alpa' => 'Alpa', 'menit_terlambat' => 'Menit terlambat',
    ];

    public function attendance(Request $request): Response
    {
        $data = $request->validate([
            'group' => ['required', 'in:guru,pegawai,kelas'],
            'school_class_id' => ['required_if:group,kelas', 'nullable', 'integer', 'exists:school_classes,id'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:'.Carbon::parse($request->string('from'))->addYear()->toDateString()],
            'format' => ['required', 'in:pdf,xlsx'],
        ]);

        $class = $data['group'] === 'kelas' ? SchoolClass::whereKey($data['school_class_id'])->firstOrFail() : null;
        $this->authorizeReport($request->user(), $class);

        [$users, $identifier, $subject] = match ($data['group']) {
            'guru' => [$this->byRole(Role::Guru), 'nip', 'Guru'],
            'pegawai' => [$this->byRole(Role::Pegawai), 'nip', 'Pegawai'],
            default => [
                User::whereHas('student', fn ($q) => $q->where('school_class_id', $class?->id)->where('status', 'aktif'))->orderBy('name')->get(),
                'nisn',
                "Siswa Kelas {$class?->name}",
            ],
        };

        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);
        $rows = AttendanceReport::rows($users, $from, $to, $identifier);
        $headings = array_values([...array_slice(self::HEADINGS, 0, 2), $identifier => Str::upper($identifier), ...array_slice(self::HEADINGS, 2)]);
        $title = "Rekap Presensi {$subject}";
        $filename = Str::slug("rekap {$subject} {$from->toDateString()} {$to->toDateString()}");

        if ($data['format'] === 'xlsx') {
            $path = tempnam(sys_get_temp_dir(), 'rekap').'.xlsx';
            SimpleExcelWriter::create($path)->noHeaderRow()->addRow($headings)->addRows($rows)->close();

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

    /** Kepala sekolah dan admin: semua rekap. Wali kelas: hanya kelas perwaliannya (rekap rapor). */
    private function authorizeReport(?User $user, ?SchoolClass $class): void
    {
        abort_unless($user !== null, 403);
        if ($user->hasAnyRole([Role::KepalaSekolah->value, Role::Admin->value])) {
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
