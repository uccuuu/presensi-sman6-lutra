<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\PrayerWindow;
use App\Models\SchoolDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Hari aktif, jam sekolah, waktu sholat, dan kalender akademik (FR-DATA-04, FR-DATA-05). */
class SchoolSettingsController extends Controller
{
    public function updateSchoolDays(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'days' => ['required', 'array', 'size:7'],
            'days.*.day' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.is_active' => ['required', 'boolean'],
            'days.*.check_in_at' => ['required', 'date_format:H:i'],
            'days.*.check_out_at' => ['required', 'date_format:H:i', 'after:days.*.check_in_at'],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['days'] as $day) {
                SchoolDay::updateOrCreate(['day' => $day['day']], $day);
            }
        });

        return $this->saved($request, 'Hari dan jam sekolah diperbarui', $data);
    }

    public function updatePrayerWindows(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'windows' => ['required', 'array', 'size:4'],
            'windows.*.type' => ['required', Rule::in(['dhuha', 'dzuhur', 'jumat', 'ashar']), 'distinct'],
            'windows.*.starts_at' => ['required', 'date_format:H:i'],
            'windows.*.ends_at' => ['required', 'date_format:H:i', 'after:windows.*.starts_at'],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['windows'] as $window) {
                PrayerWindow::updateOrCreate(['type' => $window['type']], $window);
            }
        });

        return $this->saved($request, 'Waktu sholat diperbarui', $data);
    }

    public function storeCalendarEvent(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'date' => ['required', 'date'],
            'type' => ['required', Rule::in(['libur', 'cuti_bersama', 'kokurikuler']),
                Rule::unique('calendar_events')->where('date', $request->date('date')?->toDateString())],
            'description' => ['required', 'string', 'max:150'],
        ]);

        CalendarEvent::create($data);

        return $this->saved($request, 'Kalender akademik ditambah', $data);
    }

    public function destroyCalendarEvent(Request $request, CalendarEvent $event): RedirectResponse
    {
        Gate::authorize('manage-school');

        $event->delete();

        return $this->saved($request, 'Kalender akademik dihapus', $event->only(['date', 'type', 'description']));
    }

    /** @param  array<string, mixed>  $changes */
    private function saved(Request $request, string $description, array $changes): RedirectResponse
    {
        activity('pengaturan')->causedBy($request->user())->withProperties($changes)->log($description);
        Inertia::flash('toast', ['type' => 'success', 'message' => $description.'.']);

        return back();
    }
}
