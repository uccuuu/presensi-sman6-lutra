<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ActivitySession;
use App\Models\DailyStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Koreksi presensi dengan alasan dan jejak pengubah (FR-COR-01 sampai FR-COR-05). */
class CorrectionController extends Controller
{
    public function daily(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'status' => ['required', Rule::in(['hadir', 'terlambat', 'cepat_pulang', 'izin', 'sakit', 'dinas_luar', 'alpa'])],
            'late_minutes' => ['nullable', 'integer', 'min:1', 'max:600', 'required_if:status,terlambat'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $target = User::whereKey($data['user_id'])->firstOrFail();
        $date = CarbonImmutable::parse($data['date']);
        abort_unless($this->canCorrectDaily($request->user(), $target, $date), 403);

        $status = DailyStatus::firstOrNew(['user_id' => $target->id, 'date' => $date->toDateString()]);
        $old = $status->only(['status', 'late_minutes']);
        $status->fill([
            'status' => $data['status'],
            'late_minutes' => $data['status'] === 'terlambat' ? $data['late_minutes'] : null,
            'source' => 'koreksi',
            'corrected_by' => $request->user()->id,
            'correction_reason' => $data['reason'],
        ])->save();

        activity('koreksi')->causedBy($request->user())->performedOn($status)
            ->withProperties(['old' => $old, 'new' => $status->only(['status', 'late_minutes']), 'reason' => $data['reason']])
            ->log("Koreksi status harian {$target->name} tanggal {$date->toDateString()}");

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Koreksi tersimpan.']);

        return back();
    }

    public function activity(Request $request, ActivitySession $session): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole(Role::Admin->value) || $session->activity->coach_id === $user->id, 403);

        $data = $request->validate([
            'student_id' => ['required', Rule::exists('activity_members', 'student_id')->where('activity_id', $session->activity_id)],
            'status' => ['required', Rule::in(['hadir', 'izin', 'sakit', 'alpa'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $record = $session->attendances()->firstOrNew(['student_id' => $data['student_id']]);
        $old = $record->status;
        $record->forceFill(['status' => $data['status'], 'corrected_by' => $user->id, 'correction_reason' => $data['reason']])->save();

        activity('koreksi')->causedBy($user)->performedOn($record)
            ->withProperties(['old' => $old, 'new' => $data['status'], 'reason' => $data['reason']])
            ->log('Koreksi presensi kegiatan '.$session->activity->name);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Koreksi tersimpan.']);

        return back();
    }

    /** Admin: semua; wali kelas: siswa kelas perwaliannya; guru: siswa kelas yang diajarnya hari itu. */
    private function canCorrectDaily(User $user, User $target, CarbonImmutable $date): bool
    {
        if ($user->hasRole(Role::Admin->value)) {
            return true;
        }

        $classId = $target->student?->school_class_id;
        $teacher = $user->teacher;
        if (! $classId || ! $teacher) {
            return false;
        }

        if ($user->hasRole(Role::WaliKelas->value) && $teacher->homeroomClasses()->whereKey($classId)->exists()) {
            return true;
        }

        return $date->isToday()
            && $teacher->schedules()->where('school_class_id', $classId)->where('day', $date->isoWeekday())->exists();
    }
}
