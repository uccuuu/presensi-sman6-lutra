<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\LeaveRequest;
use App\Models\User;

/** Pengajuan siswa disetujui wali kelasnya; pengajuan guru dan pegawai disetujui admin (FR-REQ-03). */
class LeaveRequestPolicy
{
    public function decide(User $user, LeaveRequest $leave): bool
    {
        $student = $leave->user->student;

        if ($student) {
            return $student->schoolClass?->homeroomTeacher?->user_id === $user->id;
        }

        return $user->hasRole(Role::Admin->value);
    }

    public function viewAttachment(User $user, LeaveRequest $leave): bool
    {
        return $user->id === $leave->user_id || $this->decide($user, $leave);
    }
}
