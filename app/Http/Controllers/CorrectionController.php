<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ActivitySession;
use App\Models\DailyStatus;
use App\Models\PrayerWindow;
use App\Models\Student;
use App\Models\User;
use App\Support\ClassAccess;
use App\Support\SchoolCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        if (! $status->exists && ! SchoolCalendar::schoolDay($date)) {
            throw ValidationException::withMessages(['date' => 'Tanggal itu bukan hari sekolah, jadi tidak ada presensi yang dikoreksi.']);
        }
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

        return $this->success('Koreksi tersimpan.');
    }

    /** Koreksi presensi sholat oleh wali kelas atau admin (PU-20). */
    public function prayer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', Rule::in(array_keys(PrayerWindow::LABELS))],
            'status' => ['required', Rule::in(['hadir', 'berhalangan', 'tidak_sholat'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $student = Student::whereKey($data['student_id'])->firstOrFail();
        $user = $request->user();
        abort_unless($user->hasRole(Role::Admin->value) || ($student->school_class_id && ClassAccess::isHomeroom($user, $student->school_class_id)), 403);
        if ($data['status'] === 'berhalangan' && $student->gender !== 'P') {
            throw ValidationException::withMessages(['status' => 'Berhalangan hanya untuk siswi.']);
        }

        $date = CarbonImmutable::parse($data['date']);
        if (! in_array($data['type'], $student->prayersOn($date), true)) {
            throw ValidationException::withMessages(['date' => 'Siswa ini tidak absen sholat '.PrayerWindow::LABELS[$data['type']].' pada tanggal itu.']);
        }

        $date = $date->toDateString();
        $record = $student->prayerAttendances()->firstOrNew(['date' => $date, 'type' => $data['type']]);
        $old = $record->status;
        $record->status = $data['status'];
        $record->save();

        activity('koreksi')->causedBy($user)->performedOn($record)
            ->withProperties(['old' => $old, 'new' => $data['status'], 'reason' => $data['reason']])
            ->log("Koreksi sholat {$data['type']} {$student->user->name} tanggal {$date}");

        return $this->success('Koreksi tersimpan.');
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

        return $this->success('Koreksi tersimpan.');
    }

    private function canCorrectDaily(User $user, User $target, CarbonImmutable $date): bool
    {
        $classId = $target->student?->school_class_id;

        return $user->hasRole(Role::Admin->value) || ($classId !== null && ClassAccess::canCorrect($user, $classId, $date));
    }
}
