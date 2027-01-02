<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\LeaveRequest;
use App\Models\User;

/** Pengajuan siswa disetujui wali kelasnya, dibantu admin bila wali kelas berhalangan; pengajuan guru dan pegawai disetujui admin (FR-REQ-03). */
class LeaveRequestPolicy
{
    public function decide(User $user, LeaveRequest $leave): bool
    {
        return $user->hasRole(Role::Admin->value)
            || $leave->user->student?->schoolClass?->homeroomTeacher?->user_id === $user->id;
    }

    /** Ubah dan batalkan: hanya pengajunya. Batas "belum diputuskan" diperiksa saat menyimpan. */
    public function manage(User $user, LeaveRequest $leave): bool
    {
        return $user->id === $leave->user_id && $user->can('attend');
    }

    public function viewAttachment(User $user, LeaveRequest $leave): bool
    {
        return $user->id === $leave->user_id || $this->decide($user, $leave);
    }
}
