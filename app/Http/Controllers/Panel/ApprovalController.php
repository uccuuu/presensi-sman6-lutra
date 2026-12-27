<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Persetujuan pengajuan guru dan pegawai oleh admin (PA-15, FR-REQ-03). */
class ApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(Role::Admin->value), 403);
        $status = in_array($request->query('status'), ['disetujui', 'ditolak'], true) ? $request->query('status') : 'menunggu';

        return Inertia::render('panel/approvals', [
            'status' => $status,
            'requests' => LeaveRequest::decidedByAdmin()
                ->where('status', $status)->with('user:id,name,avatar_path', 'user.roles:id,name')->latest()->limit(100)->get()
                ->map(fn (LeaveRequest $leave) => [
                    'id' => $leave->id,
                    'name' => $leave->user->name ?? '',
                    'avatar' => $leave->user?->avatar,
                    'role' => match (true) {
                        $leave->user?->hasRole(Role::Siswa->value) => 'Siswa',
                        $leave->user?->hasRole(Role::Pegawai->value) => 'Tenaga kependidikan',
                        default => 'Guru',
                    },
                    'type' => $leave->type,
                    'starts_on' => $leave->starts_on->toDateString(),
                    'ends_on' => $leave->ends_on->toDateString(),
                    'reason' => $leave->reason,
                    'has_attachment' => $leave->attachment_path !== null,
                    'rejection_reason' => $leave->rejection_reason,
                ]),
        ]);
    }
}
