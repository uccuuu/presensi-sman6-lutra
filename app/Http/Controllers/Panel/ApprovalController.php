<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Persetujuan pengajuan oleh admin (PA-15, FR-REQ-03): guru dan pegawai, serta siswa bila wali kelasnya berhalangan. */
class ApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(Role::Admin->value), 403);
        $status = in_array($request->query('status'), ['disetujui', 'ditolak'], true) ? $request->query('status') : 'menunggu';

        $students = $request->query('kelompok') === 'siswa';
        $withHomeroom = LeaveRequest::whereHas('user.student.schoolClass.homeroomTeacher');

        return Inertia::render('panel/approvals', [
            'status' => $status,
            'group' => $students ? 'siswa' : 'admin',
            'pending' => [
                'admin' => LeaveRequest::decidedByAdmin()->where('status', 'menunggu')->count(),
                'siswa' => (clone $withHomeroom)->where('status', 'menunggu')->count(),
            ],
            'teachers' => $students ? [] : Teacher::options(),
            'requests' => ($students ? $withHomeroom : LeaveRequest::decidedByAdmin())
                ->where('status', $status)
                ->with('user:id,name,avatar_path', 'user.roles:id,name', 'user.student.schoolClass.homeroomTeacher.user:id,name', 'user.teacher', 'substitutions')->latest()->limit(100)->get()
                ->map(fn (LeaveRequest $leave) => [
                    ...$leave->card(),
                    'role' => match (true) {
                        $leave->user?->student !== null => 'Siswa '.($leave->user->student->schoolClass->name ?? ''),
                        $leave->user?->hasRole(Role::Pegawai->value) => 'Tenaga kependidikan',
                        default => 'Guru',
                    },
                    'teacher_id' => $leave->user?->teacher?->id,
                    'classes' => $status === 'ditolak' ? [] : $leave->classesLeft(),
                    'homeroom' => $leave->user?->student?->schoolClass?->homeroomTeacher?->user?->name,
                ]),
        ]);
    }
}
