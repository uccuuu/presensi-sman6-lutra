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

        // Siswa, guru, dan pegawai memakai aplikasi pengguna (PU-03).
        if (! $isLeader && $user?->can('attend')) {
            return redirect()->route('beranda');
        }

        return Inertia::render('dashboard', [
            'summary' => $isLeader ? $this->summary() : null,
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
            'pending_leave_requests' => LeaveRequest::where('status', 'menunggu')->count(),
            'absent_today' => DailyStatus::whereDate('date', $today)->where('status', 'alpa')
                ->with('user:id,name')->limit(20)->get()
                ->map(fn (DailyStatus $status) => ['user_id' => $status->user_id, 'name' => $status->user->name ?? ''])
                ->values(),
        ];
    }
}
