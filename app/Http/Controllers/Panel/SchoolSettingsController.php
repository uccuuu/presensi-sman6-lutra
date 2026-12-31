<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\DailyStatus;
use App\Models\PrayerAttendance;
use App\Models\PrayerWindow;
use App\Models\SchoolDay;
use App\Models\SchoolProfile;
use App\Support\DailyStatusUpdater;
use App\Support\SchoolCalendar;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Hari aktif, jam sekolah, waktu sholat, dan kalender akademik (FR-DATA-04, FR-DATA-05). */
class SchoolSettingsController extends Controller
{
    /** Pengaturan (PA-12): hari sekolah, toleransi terlambat, waktu sholat, dan isi kartu pelajar; yang belum tersimpan diisi nilai awal. */
    public function index(): Response
    {
        Gate::authorize('manage-school');
        $days = SchoolDay::all()->keyBy('day');
        $windows = PrayerWindow::all()->keyBy('type');
        $defaults = ['dzuhur' => ['12:00', '12:45'], 'jumat' => ['11:45', '12:45'], 'ashar' => ['15:15', '15:45']];

        $profile = SchoolProfile::current();

        return Inertia::render('panel/settings', [
            'lateTolerance' => $profile->late_tolerance_minutes,
            'card' => [
                'vision' => $profile->vision ?? '',
                'missions' => $profile->missions ?: [''],
                'principal' => $profile->principal ?? '',
                'principal_nip' => $profile->principal_nip ?? '',
                'card_date' => $profile->card_date?->toDateString() ?? '',
            ],
            'signatureBlock' => $profile->signatureBlock(),
            'qrCode' => $profile->qrCode(),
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
            'late_tolerance_minutes' => ['nullable', 'integer', 'between:0,240'],
        ], [], ['late_tolerance_minutes' => 'toleransi terlambat']);

        DB::transaction(function () use ($data) {
            foreach ($data['days'] as $day) {
                SchoolDay::updateOrCreate(['day' => $day['day']], $day);
            }
            SchoolProfile::current()->fill(['late_tolerance_minutes' => $data['late_tolerance_minutes'] ?? null])->save();
        });

        return $this->saved($request, 'Hari dan jam sekolah diperbarui', $data);
    }

    public function updatePrayerWindows(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'windows' => ['required', 'array', 'size:'.count(PrayerWindow::LABELS)],
            'windows.*.type' => ['required', Rule::in(array_keys(PrayerWindow::LABELS)), 'distinct'],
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

    /** Isi kartu pelajar: visi, misi, dan tanda tangan kepala sekolah di sisi depan. */
    public function updateCard(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'vision' => ['nullable', 'string', 'max:500'],
            'missions' => ['present', 'array', 'max:10'],
            'missions.*' => ['nullable', 'string', 'max:300'],
            'principal' => ['nullable', 'string', 'max:150'],
            'principal_nip' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 ]+$/'],
            'card_date' => ['nullable', 'date'],
        ], ['principal_nip.regex' => 'NIP hanya berisi angka.'], [
            'vision' => 'visi', 'missions' => 'misi', 'missions.*' => 'misi', 'principal' => 'nama kepala sekolah',
            'principal_nip' => 'NIP kepala sekolah', 'card_date' => 'tanggal terbit',
        ]);
        $data['missions'] = array_values(array_filter(array_map('trim', $data['missions']), fn (string $mission) => $mission !== ''));

        SchoolProfile::current()->fill($data)->save();

        return $this->saved($request, 'Isi kartu pelajar diperbarui', $data);
    }

    /**
     * Nyalakan absen QR atau ganti kodenya. Kode baru langsung berlaku dan kode cetakan lama tidak bisa dipakai lagi,
     * mis. bila foto kode QR tersebar ke luar sekolah.
     */
    public function updateQrCode(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');
        $profile = SchoolProfile::current();
        $replaced = $profile->qr_token !== null;
        $profile->forceFill(['qr_token' => Str::random(40)])->save();

        return $this->saved($request, $replaced ? 'Kode QR presensi diganti' : 'Absen dengan kode QR dinyalakan', []);
    }

    public function destroyQrCode(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');
        SchoolProfile::current()->forceFill(['qr_token' => null])->save();

        return $this->saved($request, 'Absen dengan kode QR dimatikan', []);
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
                ->orderBy('date')->get()
                ->map(fn (CalendarEvent $event) => [
                    ...$event->only('id', 'type', 'description'),
                    'date' => $event->date->toDateString(),
                    'hours' => $event->check_in_at ? [substr($event->check_in_at, 0, 5), substr((string) $event->check_out_at, 0, 5)] : null,
                ]),
            // Isian awal jam khusus: jam biasa pada hari itu.
            'hours' => SchoolDay::where('is_active', true)->get()->mapWithKeys(fn (SchoolDay $day) => [$day->day => [substr($day->check_in_at, 0, 5), substr($day->check_out_at, 0, 5)]]),
        ]);
    }

    public function storeCalendarEvent(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $start = Carbon::parse($request->validate(['date' => ['required', 'date']])['date']);
        $special = $request->input('type') === CalendarEvent::SPECIAL_HOURS;
        $data = $request->validate([
            // Jam khusus hari lalu menghitung ulang status hari itu, jadi dibatasi seminggu ke belakang.
            'date' => ['required', 'date', ...($special ? ['after_or_equal:'.today()->subDays(7)->toDateString()] : [])],
            // Libur panjang diisi sekali; tiap tanggal tetap satu agenda sehingga bisa dihapus sendiri-sendiri.
            'ends_on' => ['nullable', 'date', 'after_or_equal:date', 'before_or_equal:'.$start->copy()->addDays(60)->toDateString()],
            'type' => ['required', Rule::in(['libur', 'cuti_bersama', 'kokurikuler', CalendarEvent::SPECIAL_HOURS])],
            'description' => ['required', 'string', 'max:150'],
            ...($special ? [
                'check_in_at' => ['required', 'date_format:H:i'],
                'check_out_at' => ['required', 'date_format:H:i', 'after:check_in_at'],
            ] : []),
        ], [], ['check_in_at' => 'jam masuk', 'check_out_at' => 'jam pulang']);

        $added = 0;
        DB::transaction(function () use ($data, $start, $special, &$added) {
            foreach (CarbonPeriod::create($start, $data['ends_on'] ?? $start) as $date) {
                if ($special) {
                    $added += (int) $this->setSpecialHours($date, $data);

                    continue;
                }
                $event = CalendarEvent::firstOrCreate(['date' => $date->toDateString(), 'type' => $data['type']], ['description' => $data['description']]);
                $added += (int) $event->wasRecentlyCreated;
                if ($event->isHoliday()) {
                    // Libur mendadak yang baru ditandai belakangan: tanda otomatis hari itu tidak berlaku lagi.
                    DailyStatus::where('date', $date->toDateString())->where('status', 'alpa')->where('source', 'otomatis')->delete();
                    PrayerAttendance::where('date', $date->toDateString())->where('status', 'tidak_sholat')->delete();
                }
            }
        });
        if ($added === 0) {
            throw ValidationException::withMessages(['type' => $special ? 'Tidak ada hari sekolah pada tanggal itu.' : 'Tanggal ini sudah ditandai dengan jenis yang sama.']);
        }

        return $this->saved($request, 'Kalender akademik ditambah', $data);
    }

    public function destroyCalendarEvent(Request $request, CalendarEvent $event): RedirectResponse
    {
        Gate::authorize('manage-school');

        $event->delete();
        if ($event->isHoliday() && $event->date->isBefore(today())) {
            // Ternyata hari sekolah: tetapkan lagi tanda yang tadi dihapus. Hari ini diurus penjadwal pada jam pulang.
            Artisan::call('presensi:tandai-alpa', ['--tanggal' => $event->date->toDateString()]);
            Artisan::call('presensi:tandai-tidak-sholat', ['--tanggal' => $event->date->toDateString()]);
        }

        if ($event->type === CalendarEvent::SPECIAL_HOURS) {
            $this->recalculate($event->date);
        }

        return $this->saved($request, 'Kalender akademik dihapus', $event->only(['date', 'type', 'description']));
    }

    /**
     * Jam masuk dan pulang untuk satu tanggal; diisi lagi untuk tanggal yang sama = diganti. Hari libur dilewati.
     *
     * @param  array<string, mixed>  $data
     */
    private function setSpecialHours(CarbonInterface $date, array $data): bool
    {
        if (! SchoolCalendar::schoolDay($date)) {
            return false;
        }
        CalendarEvent::updateOrCreate(['date' => $date->toDateString(), 'type' => CalendarEvent::SPECIAL_HOURS], Arr::only($data, ['description', 'check_in_at', 'check_out_at']));
        $this->recalculate($date);

        return true;
    }

    /** Jam hari ini atau hari lalu berubah: status yang sudah tercatat dan tanda tidak sholat dihitung ulang. */
    private function recalculate(CarbonInterface $date): void
    {
        $schoolDay = SchoolCalendar::schoolDay($date);
        if (! $schoolDay || $date->isAfter(today())) {
            return;
        }
        DailyStatusUpdater::refreshDay($date, $schoolDay);
        $closed = PrayerWindow::all()->reject(fn (PrayerWindow $window) => $schoolDay->holds($window))->pluck('type');
        PrayerAttendance::where('date', $date->toDateString())->where('status', 'tidak_sholat')->whereIn('type', $closed)->delete();
        if ($date->isBefore(today())) {
            Artisan::call('presensi:tandai-tidak-sholat', ['--tanggal' => $date->toDateString()]);
        }
    }

    /** @param  array<string, mixed>  $changes */
    private function saved(Request $request, string $description, array $changes): RedirectResponse
    {
        activity('pengaturan')->causedBy($request->user())->withProperties($changes)->log($description);

        return $this->success($description.'.');
    }
}
