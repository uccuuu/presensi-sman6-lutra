<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\ActivitySession;
use App\Models\CalendarEvent;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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
            // Pilihan anggota (seluruh siswa) menyusul setelah halaman tampil.
            'students' => Inertia::defer(fn () => Student::where('status', 'aktif')->with(['user:id,name', 'schoolClass:id,name'])->get()
                ->map(fn (Student $student) => ['id' => $student->id, 'name' => $student->user->name ?? '', 'class' => $student->schoolClass->name ?? null])
                ->sortBy('name')->values()),
            'coaches' => $this->coaches()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Semua sesi mendatang dan 30 sesi terakhir, terbaru dulu, dengan status Terjadwal/Dibuka/Selesai dan jumlah hadir.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function sessions(Activity $activity): array
    {
        $now = now();

        $sessions = fn () => $activity->sessions()->withCount(['attendances as present_count' => fn ($query) => $query->where('status', 'hadir')])
            ->orderByDesc('date')->orderByDesc('starts_at');

        return $sessions()->where('date', '>=', $now->toDateString())->get()
            ->concat($sessions()->where('date', '<', $now->toDateString())->limit(30)->get())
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

        $activity = $this->save($request, new Activity);

        return $this->success("Kelas kegiatan {$activity->name} dibuat.");
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('manage-school');

        $this->save($request, $activity);

        return $this->success('Kelas kegiatan diperbarui.');
    }

    /** Hapus kegiatan yang salah dibuat beserta anggota dan sesinya; yang sudah punya presensi tetap disimpan. */
    public function destroy(Activity $activity): RedirectResponse
    {
        Gate::authorize('manage-school');

        if ($activity->sessions()->has('attendances')->exists()) {
            return $this->failure("{$activity->name} sudah punya catatan presensi, jadi tidak bisa dihapus.");
        }
        $activity->delete();

        return $this->success("Kelas kegiatan {$activity->name} dihapus.");
    }

    /** Hapus satu sesi, atau sekalian sesi mingguan sesudahnya (hari dan jam mulai yang sama) yang belum ada presensinya. */
    public function destroySession(Request $request, ActivitySession $session): RedirectResponse
    {
        Gate::authorize('manage-school');

        if ($session->attendances()->exists()) {
            return $this->failure('Sesi ini sudah punya catatan presensi, jadi tidak bisa dihapus.');
        }
        $sessions = collect([$session]);
        if ($request->boolean('following')) {
            $sessions = $sessions->concat(ActivitySession::where('activity_id', $session->activity_id)
                ->where('date', '>', $session->date->toDateString())->where('starts_at', $session->starts_at)->doesntHave('attendances')->get()
                ->filter(fn (ActivitySession $next) => $next->date->dayOfWeek === $session->date->dayOfWeek));
        }
        ActivitySession::destroy($sessions->pluck('id'));

        return $this->success($sessions->count() > 1 ? "{$sessions->count()} sesi dihapus." : 'Sesi dihapus.');
    }

    public function syncMembers(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'student_ids' => ['present', 'array'],
            'student_ids.*' => ['integer', 'distinct', 'exists:students,id'],
        ]);

        $activity->members()->sync($data['student_ids']);

        return $this->success('Anggota diperbarui.');
    }

    public function storeSession(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('manage-school');

        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::parse($request->string('date')->toString());
        $yearEnd = AcademicYear::where('is_active', true)->first()?->ends_on;
        $limit = $yearEnd && $yearEnd->gte($date) ? $yearEnd : $date->addYear();
        $data = $request->validate([
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'repeat_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date', 'before_or_equal:'.$limit->toDateString()],
        ], [
            'repeat_until.after_or_equal' => 'Tanggal akhir pengulangan tidak boleh sebelum tanggal sesi pertama.',
            'repeat_until.before_or_equal' => 'Pengulangan paling lama sampai '.$limit->translatedFormat('j F Y').'.',
        ]);

        $dates = collect(range(0, (int) $date->diffInWeeks($data['repeat_until'] ?? $date)))->map(fn (int $week) => $date->addWeeks($week)->toDateString());
        $events = CalendarEvent::whereIn('date', $dates)->get();
        $taken = $activity->sessions()->where('starts_at', 'like', $data['starts_at'].'%')->whereIn('date', $dates)->get()->map(fn (ActivitySession $session) => $session->date->toDateString());

        // Sesi kokurikuler hanya pada tanggal kokurikuler di kalender akademik (FR-ACT-03).
        $marked = $events->where('type', 'kokurikuler')->map(fn (CalendarEvent $event) => $event->date->toDateString());
        $holidays = $events->filter->isHoliday()->map(fn (CalendarEvent $event) => $event->date->toDateString());
        $open = match (true) {
            $activity->type === 'kokurikuler' => $dates->intersect($marked),
            $dates->count() > 1 => $dates->diff($holidays),
            default => $dates,
        };
        $new = $open->diff($taken);
        if ($new->isEmpty()) {
            throw ValidationException::withMessages(['date' => match (true) {
                $open->isNotEmpty() => 'Sesi pada tanggal dan jam ini sudah ada.',
                $activity->type === 'kokurikuler' => 'Tanggal ini belum ditandai sebagai hari kokurikuler di kalender akademik.',
                default => 'Semua tanggalnya hari libur di kalender akademik.',
            }]);
        }

        $activity->sessions()->createMany($new->map(fn (string $day) => ['date' => $day, 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at']]));
        $skipped = $dates->count() - $new->count();

        return $this->success($dates->count() === 1 ? 'Sesi ditambahkan.' : "{$new->count()} sesi ditambahkan."
            .($skipped ? " {$skipped} tanggal dilewati karena ".($activity->type === 'kokurikuler' ? 'tidak ditandai kokurikuler' : 'hari libur').' atau sesinya sudah ada.' : ''));
    }

    /** Guru atau tenaga kependidikan yang dipilih sebagai pembina sekaligus mendapat peran pembina. */
    private function save(Request $request, Activity $activity): Activity
    {
        $activity->fill($request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(['ekstrakurikuler', 'kokurikuler'])],
            'coach_id' => ['nullable', Rule::in([$activity->coach_id, ...$this->coaches()->pluck('id')])],
        ]))->save();
        $activity->coach?->assignRole(Role::Pembina->value);

        return $activity;
    }

    /** @return Builder<User> akun aktif yang bisa menjadi pembina, termasuk pembina dari luar sekolah (FR-ACT-05) */
    private function coaches(): Builder
    {
        return User::role([Role::Guru->value, Role::Pegawai->value, Role::Pembina->value])->where('is_active', true);
    }
}
