<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\PrayerAttendance;
use App\Models\User;

/** Swafoto sholat: pemilik, wali kelasnya, admin, dan kepala sekolah (FR-PHOTO-04). */
class PrayerAttendancePolicy
{
    public function viewPhoto(User $user, PrayerAttendance $prayer): bool
    {
        $student = $prayer->student;

        return $user->id === $student->user_id
            || $user->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value])
            || $student->schoolClass?->homeroomTeacher?->user_id === $user->id;
    }
}
