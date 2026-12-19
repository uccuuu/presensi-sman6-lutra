<?php

namespace App\Support;

use App\Models\DailyStatus;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Rekap status harian per orang dalam rentang tanggal (FR-REP-01, FR-REP-02, FR-REP-04). */
class AttendanceReport
{
    public const COLUMNS = ['hadir', 'terlambat', 'cepat_pulang', 'izin', 'sakit', 'dinas_luar', 'alpa'];

    /**
     * Terlambat dihitung dari menit terlambat, sehingga hari yang juga cepat pulang tetap terhitung terlambat.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, array<int|string, int|string>>
     */
    public static function rows(Collection $users, CarbonInterface $from, CarbonInterface $to, string $identifierLabel): array
    {
        $stats = DailyStatus::query()
            ->whereIn('user_id', $users->pluck('id'))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->groupBy('user_id');

        return $users->values()->map(function (User $user, int $index) use ($stats, $identifierLabel) {
            $days = $stats->get($user->id, collect());
            $counts = array_fill_keys(self::COLUMNS, 0);
            foreach ($days as $day) {
                $counts[$day->status]++;
            }
            $late = $days->whereNotNull('late_minutes');

            return [
                'no' => $index + 1,
                'nama' => $user->name,
                $identifierLabel => $user->username,
                ...$counts,
                'terlambat' => $late->count(),
                'menit_terlambat' => (int) $late->sum('late_minutes'),
            ];
        })->all();
    }
}
