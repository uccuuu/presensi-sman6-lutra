<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\SchoolClass;
use App\Models\Substitution;
use App\Models\User;
use Carbon\CarbonInterface;

/** Siapa boleh melihat dan mengoreksi data kehadiran sebuah kelas (FR-ATT-10, FR-PRAY-05). */
class ClassAccess
{
    /** Kelas perwalian aktif milik wali kelas ini, atau null. */
    public static function homeroomClass(User $user): ?SchoolClass
    {
        if (! $user->hasRole(Role::WaliKelas->value) || ! $user->teacher) {
            return null;
        }

        return $user->teacher->homeroomClasses()
            ->inActiveYear()
            ->first();
    }

    public static function isHomeroom(User $user, int $classId): bool
    {
        return self::homeroomClass($user)?->id === $classId;
    }

    /** Admin: semua; wali kelas: kelasnya kapan saja; guru: kelas yang diajar atau digantikannya pada hari itu, hanya hari ini. */
    public static function canCorrect(User $user, int $classId, CarbonInterface $date): bool
    {
        if ($user->hasRole(Role::Admin->value) || self::isHomeroom($user, $classId)) {
            return true;
        }

        return $date->isToday() && $user->teacher !== null
            && ($user->teacher->schedules()->inActiveYear()->where('school_class_id', $classId)->where('day', $date->isoWeekday())->exists()
                || Substitution::approved()->where('teacher_id', $user->teacher->id)->where('school_class_id', $classId)->where('date', $date->toDateString())->exists());
    }
}
