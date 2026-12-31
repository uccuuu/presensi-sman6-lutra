<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivitySession;
use App\Models\CalendarEvent;
use App\Models\Student;
use App\Models\User;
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

    public function destroySession(ActivitySession $session): RedirectResponse
    {
        Gate::authorize('manage-school');

        if ($session->attendances()->exists()) {
            return $this->failure('Sesi ini sudah punya catatan presensi, jadi tidak bisa dihapus.');
        }
        $session->delete();

        return $this->success('Sesi dihapus.');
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

        $data = $request->validate([
            'date' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
        ]);

        // Sesi kokurikuler hanya pada tanggal kokurikuler di kalender akademik (FR-ACT-03).
        if ($activity->type === 'kokurikuler'
            && ! CalendarEvent::where('date', $data['date'])->where('type', 'kokurikuler')->exists()) {
            throw ValidationException::withMessages(['date' => 'Tanggal ini belum ditandai sebagai hari kokurikuler di kalender akademik.']);
        }

        $activity->sessions()->create($data);

        return $this->success('Sesi ditambahkan.');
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
