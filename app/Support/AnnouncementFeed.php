<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Pengumuman untuk penerima dan pengirimnya. Penerima: semua, jenjang/kelasnya, atau kegiatan yang diikutinya. */
class AnnouncementFeed
{
    /**
     * Enam pengumuman terakhir kiriman pengguna, untuk dilihat lagi atau dihapus.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function sentBy(User $user): array
    {
        return Announcement::where('author_id', $user->id)->latest()->limit(6)->get()
            ->map(fn (Announcement $announcement) => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'image' => $announcement->image,
                'target' => $announcement->targetLabel(),
                'date' => $announcement->created_at?->toDateString(),
            ])->all();
    }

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
