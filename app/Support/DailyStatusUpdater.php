<?php

namespace App\Support;

use App\Models\DailyStatus;
use App\Models\SchoolDay;
use App\Models\User;
use Carbon\CarbonInterface;

/** Menentukan status harian dari presensi masuk dan pulang (Tabel 3.3.1 SRS). */
class DailyStatusUpdater
{
    /** Jam hari ini atau hari lalu baru diubah di kalender: hitung ulang status yang hadir; izin, sakit, dan koreksi tetap. */
    public static function refreshDay(CarbonInterface $date, SchoolDay $schoolDay): void
    {
        User::whereHas('attendances', fn ($query) => $query->where('date', $date->toDateString()))
            ->whereHas('dailyStatuses', fn ($query) => $query->where('date', $date->toDateString())->whereIn('status', ['hadir', 'terlambat', 'cepat_pulang']))
            ->chunkById(500, fn ($users) => $users->each(fn (User $user) => self::refresh($user, $date, $schoolDay)));
    }

    public static function refresh(User $user, CarbonInterface $date, SchoolDay $schoolDay): DailyStatus
    {
        $status = DailyStatus::firstOrNew(['user_id' => $user->id, 'date' => $date->toDateString()]);

        // Koreksi oleh guru, wali kelas, pembina, atau admin adalah data yang berlaku (FR-COR-05).
        if ($status->source === 'koreksi') {
            return $status;
        }

        $records = $user->attendances()->where('date', $date->toDateString())->get()->keyBy('type');
        $checkIn = $records->get('masuk');
        $checkOut = $records->get('pulang');
        $checkInLimit = $date->setTimeFromTimeString($schoolDay->check_in_at);
        $checkOutTime = $date->setTimeFromTimeString($schoolDay->check_out_at);

        $lateMinutes = $checkIn && $checkIn->recorded_at->gt($checkInLimit)
            ? (int) ceil($checkInLimit->diffInSeconds($checkIn->recorded_at) / 60)
            : null;

        $status->fill([
            'status' => match (true) {
                $checkOut !== null && $checkOut->recorded_at->lt($checkOutTime) => 'cepat_pulang',
                $checkIn === null || $lateMinutes !== null => 'terlambat',
                default => 'hadir',
            },
            'late_minutes' => $lateMinutes,
            'missing_check_in' => $checkIn === null,
            'missing_check_out' => $checkOut === null,
            'source' => 'otomatis',
        ])->save();

        return $status;
    }
}
