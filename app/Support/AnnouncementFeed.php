<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Pengumuman yang ditujukan ke pengguna: semua, jenjang/kelasnya, atau kegiatan yang diikutinya. */
class AnnouncementFeed
{
    /** @return Builder<Announcement> */
    public static function for(User $user): Builder
    {
        $student = $user->student;
        $class = $student?->schoolClass;

        return Announcement::query()
            ->where(function (Builder $q) use ($student, $class) {
                $q->where('target_type', 'semua');
                if ($class) {
                    $q->orWhere(fn ($q) => $q->where('target_type', 'jenjang')->where('target_id', $class->grade))
                        ->orWhere(fn ($q) => $q->where('target_type', 'kelas')->where('target_id', $class->id));
                }
                if ($student) {
                    $q->orWhere(fn ($q) => $q->where('target_type', 'kegiatan')->whereIn('target_id', $student->activities()->select('activities.id')));
                }
            })
            ->latest();
    }
}
