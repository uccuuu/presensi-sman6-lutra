<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivitySession;
use App\Models\CalendarEvent;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin mengelola kelas kegiatan, anggota, dan sesi (FR-ACT-01 sampai FR-ACT-03). */
class ActivityController extends Controller
{
    /** Kelola kelas kegiatan dan sesi (PA-14): daftar kegiatan, rincian kegiatan terpilih, anggota, dan sesi. */
    public function index(Request $request): Response
    {
        Gate::authorize('manage-school');
        $activities = Activity::withCount('members')->with('coach:id,name')->orderBy('name')->get();
        $selected = $activities->firstWhere('id', $request->integer('kegiatan')) ?? $activities->first();

        return Inertia::render('panel/activities', [
            'activities' => $activities->map(fn (Activity $activity) => [
                'id' => $activity->id,
                'name' => $activity->name,
                'type' => $activity->type,
                'coach_id' => $activity->coach_id,
                'coach' => $activity->coach?->name,
                'members_count' => $activity->members_count,
            ]),
            'selected' => $selected?->id,
            'members' => $selected?->members()->pluck('students.id') ?? [],
            'sessions' => $selected ? self::sessions($selected) : [],
            'students' => Student::where('status', 'aktif')->with(['user:id,name', 'schoolClass:id,name'])->get()
                ->map(fn (Student $student) => ['id' => $student->id, 'name' => $student->user->name ?? '', 'class' => $student->schoolClass->name ?? null])
                ->sortBy('name')->values(),
            'coaches' => User::role(Role::Pembina->value)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Sesi terbaru dulu dengan status Terjadwal/Dibuka/Selesai dan jumlah hadir.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function sessions(Activity $activity): array
    {
        $now = now();

        return $activity->sessions()->withCount(['attendances as present_count' => fn ($query) => $query->where('status', 'hadir')])
            ->orderByDesc('date')->limit(30)->get()
            ->map(function (ActivitySession $session) use ($now): array {
                $date = $session->date->toDateString();
                $start = substr((string) $session->starts_at, 0, 5);
                $end = substr((string) $session->ends_at, 0, 5);
                $state = match (true) {
                    $date > $now->toDateString() || ($date === $now->toDateString() && $now->format('H:i') < $start) => 'terjadwal',
                    $date === $now->toDateString() && $now->format('H:i') <= $end => 'dibuka',
                    default => 'selesai',
                };

                return ['id' => $session->id, 'date' => $date, 'starts_at' => $start, 'ends_at' => $end, 'state' => $state, 'present' => (int) $session->getAttribute('present_count')];
            })->values()->all();
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $activity = Activity::create($this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Kelas kegiatan {$activity->name} dibuat."]);

        return back();
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('manage-school');

        $activity->update($this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kelas kegiatan diperbarui.']);

        return back();
    }

    public function syncMembers(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'student_ids' => ['present', 'array'],
            'student_ids.*' => ['integer', 'distinct', 'exists:students,id'],
        ]);

        $activity->members()->sync($data['student_ids']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Anggota diperbarui.']);

        return back();
    }

    public function storeSession(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'date' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
        ]);

        // Sesi kokurikuler hanya pada tanggal kokurikuler di kalender akademik (FR-ACT-03).
        if ($activity->type === 'kokurikuler'
            && ! CalendarEvent::whereDate('date', $data['date'])->where('type', 'kokurikuler')->exists()) {
            throw ValidationException::withMessages(['date' => 'Tanggal ini belum ditandai sebagai hari kokurikuler di kalender akademik.']);
        }

        $activity->sessions()->create($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sesi ditambahkan.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(['ekstrakurikuler', 'kokurikuler'])],
            // Pembina wajib akun berperan pembina; pembina dari luar sekolah hanya punya peran ini (FR-ACT-05).
            'coach_id' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('id', User::role(Role::Pembina->value)->select('id')))],
        ]);
    }
}
