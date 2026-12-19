<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\User;

/** Swafoto presensi hanya untuk pemilik, wali kelas terkait, admin, dan kepala sekolah (FR-PHOTO-04). */
class AttendancePolicy
{
    public function viewPhoto(User $user, Attendance $attendance): bool
    {
        if ($user->id === $attendance->user_id || $user->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value])) {
            return true;
        }

        return $attendance->user->student?->schoolClass?->homeroomTeacher?->user_id === $user->id;
    }
}
