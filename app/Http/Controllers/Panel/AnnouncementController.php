<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\AnnouncementFeed;
use Illuminate\Http\Request;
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
            ? SchoolClass::inActiveYear()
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
            'sent' => AnnouncementFeed::sentBy($user),
        ]);
    }
}
