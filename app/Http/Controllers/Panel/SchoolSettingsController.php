<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\PrayerWindow;
use App\Models\SchoolDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Hari aktif, jam sekolah, waktu sholat, dan kalender akademik (FR-DATA-04, FR-DATA-05). */
class SchoolSettingsController extends Controller
{
    /** Pengaturan (PA-12): tujuh hari sekolah dan empat waktu sholat; yang belum tersimpan diisi nilai awal. */
    public function index(): Response
    {
        Gate::authorize('manage-school');
        $days = SchoolDay::all()->keyBy('day');
        $windows = PrayerWindow::all()->keyBy('type');
        $defaults = ['dhuha' => ['07:00', '07:30'], 'dzuhur' => ['12:00', '12:45'], 'jumat' => ['11:45', '12:45'], 'ashar' => ['15:15', '15:45']];

        return Inertia::render('panel/settings', [
            'days' => collect(range(1, 7))->map(fn (int $day) => [
                'day' => $day,
                'is_active' => (bool) ($days[$day]->is_active ?? $day <= 5),
                'check_in_at' => substr((string) ($days[$day]->check_in_at ?? '07:30'), 0, 5),
                'check_out_at' => substr((string) ($days[$day]->check_out_at ?? '16:15'), 0, 5),
            ]),
            'windows' => collect($defaults)->map(fn (array $default, string $type) => [
                'type' => $type,
                'starts_at' => substr((string) ($windows[$type]->starts_at ?? $default[0]), 0, 5),
                'ends_at' => substr((string) ($windows[$type]->ends_at ?? $default[1]), 0, 5),
            ])->values(),
        ]);
    }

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

    /** Kalender akademik (PA-13): agenda satu bulan. */
    public function calendar(Request $request): Response
    {
        Gate::authorize('manage-school');
        $month = $request->validate(['bulan' => ['nullable', 'date_format:Y-m']])['bulan'] ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d', "{$month}-01")->startOfDay();

        return Inertia::render('panel/calendar', [
            'month' => $month,
            'events' => CalendarEvent::whereBetween('date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
                ->orderBy('date')->get(['id', 'date', 'type', 'description'])
                ->map(fn (CalendarEvent $event) => [...$event->only('id', 'type', 'description'), 'date' => substr((string) $event->getRawOriginal('date'), 0, 10)]),
        ]);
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
