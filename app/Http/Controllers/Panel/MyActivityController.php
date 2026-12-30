<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityAttendance;
use App\Models\Student;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Kegiatan saya untuk pembina (PA-01, FR-ACT-04): sesi dan kehadiran anggota beserta koreksinya. */
class MyActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user?->hasRole(Role::Pembina->value), 403);

        $activities = Activity::where('coach_id', $user->id)->withCount('members')->orderBy('name')->get();
        $activity = $activities->firstWhere('id', $request->integer('kegiatan')) ?? $activities->first();
        $sessions = $activity ? ActivityController::sessions($activity) : [];
        // Bawaan: sesi yang sedang dibuka atau sesi terakhir yang sudah lewat.
        $session = collect($sessions)->firstWhere('id', $request->integer('sesi'))
            ?? collect($sessions)->first(fn ($item) => $item['state'] !== 'terjadwal')
            ?? collect($sessions)->first();

        $attendance = [];
        if ($activity && $session) {
            $records = ActivityAttendance::where('activity_session_id', $session['id'])->get()->keyBy('student_id');
            $attendance = $activity->members()->with(['user:id,name', 'schoolClass:id,name'])->get()
                ->map(fn (Student $student) => [
                    'student_id' => $student->id,
                    'name' => $student->user->name ?? '',
                    'class' => $student->schoolClass->name ?? null,
                    'status' => $records->get($student->id)?->status,
                    'time' => $records->get($student->id)?->recorded_at?->format('H:i'),
                    'method' => $records->get($student->id)?->method,
                ])->sortBy('name')->values();
        }

        return Inertia::render('panel/my-activities', [
            'activities' => $activities->map(fn (Activity $item) => ['id' => $item->id, 'name' => $item->name, 'type' => $item->type, 'members_count' => $item->members_count]),
            'selected' => $activity?->id,
            'sessions' => $sessions,
            'session' => $session,
            'attendance' => $attendance,
        ]);
    }
}
