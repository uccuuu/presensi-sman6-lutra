<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\ActivityAttendance;
use App\Models\DailyStatus;
use App\Models\PrayerAttendance;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Rekap status harian per orang dalam rentang tanggal (FR-REP-01, FR-REP-02, FR-REP-04). */
class AttendanceReport
{
    public const COLUMNS = ['hadir', 'terlambat', 'cepat_pulang', 'izin', 'sakit', 'dinas_luar', 'alpa'];

    /** Kolom tiap jenis rekap, setelah no, nama, dan NIP/NISN. */
    public const DAILY = [...self::COLUMNS, 'menit_terlambat'];

    public const PRAYER = ['hadir', 'berhalangan', 'tidak_sholat'];

    public const ACTIVITY = ['sesi', 'hadir', 'izin', 'sakit', 'alpa'];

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

    /**
     * Sholat siswa, dihitung dari semua jenis sholat (Dhuha, Dzuhur, Jumat, Ashar).
     *
     * @param  Collection<int, User>  $students  dengan relasi student
     * @return array<int, array<int|string, int|string>>
     */
    public static function prayerRows(Collection $students, CarbonInterface $from, CarbonInterface $to): array
    {
        $records = PrayerAttendance::query()
            ->whereIn('student_id', $students->pluck('student.id'))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->groupBy('student_id');

        return self::perStudent($students, fn (int $studentId) => array_map(
            fn (string $status) => $records->get($studentId, collect())->where('status', $status)->count(),
            array_combine(self::PRAYER, self::PRAYER),
        ));
    }

    /**
     * Sesi tanpa catatan presensi dihitung alpa.
     *
     * @param  Collection<int, User>  $students  anggota kegiatan, dengan relasi student
     * @return array<int, array<int|string, int|string>>
     */
    public static function activityRows(Activity $activity, Collection $students, CarbonInterface $from, CarbonInterface $to): array
    {
        $sessionIds = $activity->sessions()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->pluck('id');
        $records = ActivityAttendance::whereIn('activity_session_id', $sessionIds)->get()->groupBy('student_id');

        return self::perStudent($students, function (int $studentId) use ($records, $sessionIds) {
            $mine = $records->get($studentId, collect());
            $counts = ['sesi' => $sessionIds->count()];
            foreach (['hadir', 'izin', 'sakit'] as $status) {
                $counts[$status] = $mine->where('status', $status)->count();
            }

            return [...$counts, 'alpa' => $counts['sesi'] - $counts['hadir'] - $counts['izin'] - $counts['sakit']];
        });
    }

    /**
     * @param  Collection<int, User>  $students
     * @param  callable(int): array<string, int>  $counts
     * @return array<int, array<int|string, int|string>>
     */
    private static function perStudent(Collection $students, callable $counts): array
    {
        return $students->values()->map(fn (User $user, int $index) => [
            'no' => $index + 1,
            'nama' => $user->name,
            'nisn' => $user->username,
            ...$counts((int) $user->student?->id),
        ])->all();
    }
}
