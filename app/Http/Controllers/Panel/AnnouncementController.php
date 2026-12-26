<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Buat pengumuman (PA-02, FR-ANN-01): admin dan kepala sekolah ke semua, jenjang, kelas,
 * atau kelas kegiatan; pembina hanya ke kelas kegiatannya. Pengiriman tetap lewat
 * announcements.store yang memeriksa hak pengirim.
 */
class AnnouncementController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user?->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value, Role::Pembina->value]), 403);
        $schoolWide = $user->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value]);
        $active = fn ($query) => $query->where('status', 'aktif');

        $classes = $schoolWide
            ? SchoolClass::whereHas('academicYear', fn ($year) => $year->where('is_active', true))
                ->withCount(['students' => $active])->orderBy('grade')->orderBy('name')->get()
            : collect();
        $activities = Activity::when(! $schoolWide, fn ($query) => $query->where('coach_id', $user->id))
            ->withCount(['members' => $active])->orderBy('name')->get();

        return Inertia::render('panel/announcements', [
            'schoolWide' => $schoolWide,
            'everyone' => $schoolWide ? User::where('is_active', true)->count() : 0,
            'grades' => $classes->groupBy('grade')->map(fn ($group, $grade) => [
                'id' => (int) $grade, 'name' => "Kelas {$grade}", 'count' => (int) $group->sum('students_count'),
            ])->values(),
            'classes' => $classes->map(fn (SchoolClass $class) => [
                'id' => $class->id, 'name' => $class->name, 'count' => (int) $class->getAttribute('students_count'),
            ]),
            'activities' => $activities->map(fn (Activity $activity) => [
                'id' => $activity->id, 'name' => $activity->name, 'count' => (int) $activity->getAttribute('members_count'),
            ]),
            'sent' => Announcement::where('author_id', $user->id)->latest()->limit(6)->get()
                ->map(fn (Announcement $announcement) => [
                    'id' => $announcement->id,
                    'title' => $announcement->title,
                    'target' => $this->targetLabel($announcement, $classes, $activities),
                    'date' => $announcement->created_at?->toDateString(),
                ]),
        ]);
    }

    /**
     * @param  Collection<int, SchoolClass>  $classes
     * @param  Collection<int, Activity>  $activities
     */
    private function targetLabel(Announcement $announcement, $classes, $activities): string
    {
        return match ($announcement->target_type) {
            'semua' => 'Semua',
            'jenjang' => "Kelas {$announcement->target_id}",
            'kelas' => 'Kelas '.($classes->firstWhere('id', $announcement->target_id)->name ?? SchoolClass::find($announcement->target_id)->name ?? '-'),
            default => $activities->firstWhere('id', $announcement->target_id)->name ?? Activity::find($announcement->target_id)->name ?? 'Kelas kegiatan',
        };
    }
}
