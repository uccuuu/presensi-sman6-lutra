<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Admin mengelola kelas kegiatan, anggota, dan sesi (FR-ACT-01 sampai FR-ACT-03). */
class ActivityController extends Controller
{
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
