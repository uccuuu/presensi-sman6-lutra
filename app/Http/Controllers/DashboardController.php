<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\DailyStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Dasbor: ringkasan hari ini per kelompok dan daftar tindak lanjut untuk pimpinan (FR-REP-05). */
class DashboardController extends Controller
{
    private const GROUPS = ['guru' => Role::Guru, 'pegawai' => Role::Pegawai, 'siswa' => Role::Siswa];

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $isLeader = $user?->hasAnyRole([Role::KepalaSekolah->value, Role::Admin->value, Role::SuperAdmin->value]) ?? false;

        // Siswa, guru, dan pegawai memakai aplikasi pengguna (PU-03), termasuk guru yang juga pembina karena ia tetap harus absen.
        if (! $isLeader && $user?->can('attend')) {
            return redirect()->route('beranda');
        }

        // Pembina dari luar sekolah langsung ke Kegiatan saya (PA-01).
        if (! $isLeader && $user?->hasRole(Role::Pembina->value)) {
            return redirect()->route('panel.my-activities.index');
        }

        return Inertia::render('panel/dashboard', [
            'summary' => $isLeader ? $this->summary() : null,
            'now' => now()->format('H:i'),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(): array
    {
        $today = today()->toDateString();

        $groups = collect(self::GROUPS)->map(function (Role $role) use ($today) {
            $members = User::role($role->value)->where('is_active', true);
            $counts = DailyStatus::whereDate('date', $today)
                ->whereIn('user_id', (clone $members)->select('id'))
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->map(fn ($total) => (int) $total);

            return [
                'total' => (clone $members)->count(),
                'statuses' => $counts,
                'not_yet' => (clone $members)->count() - $counts->sum(),
            ];
        });

        return [
            'date' => $today,
            'groups' => $groups,
            'pending_leave_requests' => LeaveRequest::decidedByAdmin()->where('status', 'menunggu')->count(),
            'pending_student_leaves' => LeaveRequest::whereHas('user.student.schoolClass.homeroomTeacher')->where('status', 'menunggu')->count(),
            'late_today' => DailyStatus::whereDate('date', $today)->where('status', 'terlambat')
                ->with('user:id,name')->orderByDesc('late_minutes')->limit(5)->get()
                ->map(fn (DailyStatus $status) => ['user_id' => $status->user_id, 'name' => $status->user->name ?? '', 'minutes' => (int) $status->late_minutes])
                ->values(),
            'week' => $this->week(),
            'absent_today' => DailyStatus::whereDate('date', $today)->where('status', 'alpa')
                ->with('user:id,name')->limit(20)->get()
                ->map(fn (DailyStatus $status) => ['user_id' => $status->user_id, 'name' => $status->user->name ?? ''])
                ->values(),
        ];
    }

    /**
     * Persentase hadir (hadir, terlambat, cepat pulang) dari status yang tercatat,
     * untuk 7 hari terakhir yang punya data; hari libur tanpa catatan dilewati.
     *
     * @return array<int, array{date: string, percent: int}>
     */
    private function week(): array
    {
        return DailyStatus::whereDate('date', '>', today()->subDays(7)->toDateString())
            ->whereDate('date', '<=', today()->toDateString())
            ->selectRaw("date, count(*) as total, sum(case when status in ('hadir','terlambat','cepat_pulang') then 1 else 0 end) as present")
            ->groupBy('date')->orderBy('date')->toBase()->get()
            ->map(fn (object $row): array => [
                'date' => substr((string) $row->date, 0, 10),
                'percent' => (int) round(100 * (int) $row->present / max(1, (int) $row->total)),
            ])->values()->all();
    }
}
