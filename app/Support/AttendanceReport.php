<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\ActivityAttendance;
use App\Models\ActivitySession;
use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\DailyStatus;
use App\Models\PrayerAttendance;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Rekap jumlah per orang dalam rentang tanggal (FR-REP-01, FR-REP-02, FR-REP-04): hari sekolah, rincian status,
 * dan persentase kehadiran. Setiap hari sekolah setiap orang punya satu status (presensi:tandai-alpa), jadi
 * jumlah status = hari sekolah yang tercatat.
 */
class AttendanceReport
{
    public const STATUSES = ['hadir', 'terlambat', 'cepat_pulang', 'dinas_luar', 'izin', 'sakit', 'alpa'];

    /** Kolom rekap guru dan tenaga kependidikan, setelah no, nama, dan NIP. */
    public const STAFF = ['hari_sekolah', ...self::STATUSES, 'menit_terlambat', 'masuk_qr', 'persen_hadir'];

    /** Siswa tidak punya dinas luar. */
    public const STUDENT = ['hari_sekolah', 'hadir', 'terlambat', 'cepat_pulang', 'izin', 'sakit', 'alpa', 'menit_terlambat', 'masuk_qr', 'persen_hadir'];

    public const PRAYER = ['hadir', 'berhalangan', 'tidak_sholat', 'persen_sholat'];

    public const ACTIVITY = ['sesi', 'hadir', 'izin', 'sakit', 'alpa', 'persen_hadir'];

    /** Judul kolom di layar dan Excel. */
    public const LABELS = [
        'no' => 'No', 'nama' => 'Nama', 'nip' => 'NIP', 'nisn' => 'NISN', 'hari_sekolah' => 'Hari sekolah',
        'hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'cepat_pulang' => 'Cepat pulang', 'dinas_luar' => 'Dinas luar',
        'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa', 'menit_terlambat' => 'Total menit terlambat',
        'persen_hadir' => '% Kehadiran', 'berhalangan' => 'Berhalangan', 'tidak_sholat' => 'Tidak sholat',
        'persen_sholat' => '% Sholat', 'sesi' => 'Sesi', 'masuk_qr' => 'Absen masuk pakai QR',
    ];

    /** Batas kehadiran yang ditandai perlu perhatian. */
    public const THRESHOLD = 80.0;

    /**
     * Hadir = datang tepat waktu dan pulang sesuai jam; terlambat dihitung dari menit terlambat sehingga hari yang
     * juga cepat pulang tetap terhitung terlambat. % kehadiran = hari tidak izin/sakit/alpa dibagi hari sekolah.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, array<string, int|float|string|null>>
     */
    public static function rows(Collection $users, CarbonInterface $from, CarbonInterface $to, string $identifierLabel): array
    {
        // toBase: ratusan ribu baris (semua kelas satu semester) terlalu lambat bila tiap baris menjadi model.
        $stats = DailyStatus::query()
            ->whereIn('user_id', $users->pluck('id'))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->toBase()->get(['user_id', 'status', 'late_minutes'])
            ->groupBy('user_id');
        // Cara absen masuk: sisanya swafoto, jadi cukup jumlah yang memakai kode QR.
        $byQr = Attendance::whereIn('user_id', $users->pluck('id'))->where('type', 'masuk')->where('method', 'qr')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id');
        $columns = $identifierLabel === 'nip' ? self::STAFF : self::STUDENT;

        return $users->values()->map(function (User $user, int $index) use ($stats, $byQr, $identifierLabel, $columns) {
            $days = $stats->get($user->id, collect());
            $counts = array_fill_keys(self::STATUSES, 0);
            foreach ($days as $day) {
                $counts[$day->status]++;
            }
            $late = $days->whereNotNull('late_minutes');
            $absent = $counts['izin'] + $counts['sakit'] + $counts['alpa'];
            $row = [
                'hari_sekolah' => $days->count(),
                ...$counts,
                'terlambat' => $late->count(),
                'menit_terlambat' => (int) $late->sum('late_minutes'),
                'masuk_qr' => (int) ($byQr[$user->id] ?? 0),
                'persen_hadir' => self::percent($days->count() - $absent, $days->count()),
            ];

            return ['no' => $index + 1, 'nama' => $user->name, $identifierLabel => $user->username, ...array_intersect_key($row, array_flip($columns))];
        })->all();
    }

    /**
     * Sholat siswa, dihitung dari semua jenis sholat (Dzuhur atau Jumat, Ashar). Berhalangan tidak ikut dihitung
     * dalam % sholat.
     *
     * @param  Collection<int, User>  $students  dengan relasi student
     * @return array<int, array<string, int|float|string|null>>
     */
    public static function prayerRows(Collection $students, CarbonInterface $from, CarbonInterface $to): array
    {
        $records = PrayerAttendance::query()
            ->whereIn('student_id', $students->pluck('student.id'))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->toBase()->get(['student_id', 'status'])
            ->groupBy('student_id');

        return self::perStudent($students, function (int $studentId) use ($records) {
            $mine = $records->get($studentId, collect());
            $counts = [];
            foreach (['hadir', 'berhalangan', 'tidak_sholat'] as $status) {
                $counts[$status] = $mine->where('status', $status)->count();
            }

            return [...$counts, 'persen_sholat' => self::percent($counts['hadir'], $counts['hadir'] + $counts['tidak_sholat'])];
        });
    }

    /**
     * Sesi yang sudah selesai tanpa catatan presensi dihitung alpa, kecuali jatuh di hari libur dan tidak ada yang hadir.
     * Siswa yang sudah lulus, pindah, atau keluar dihitung sampai hari terakhirnya di sekolah.
     *
     * @param  Collection<int, User>  $students  anggota kegiatan, dengan relasi student
     * @return array<int, array<string, int|float|string|null>>
     */
    public static function activityRows(Activity $activity, Collection $students, CarbonInterface $from, CarbonInterface $to): array
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $holidays = CalendarEvent::holidays()->whereBetween('date', $range)->get()->map(fn (CalendarEvent $event) => $event->date->toDateString())->all();
        $sessions = $activity->sessions()->whereBetween('date', $range)->withCount('attendances')->get()
            ->filter(fn (ActivitySession $session) => (int) $session->getAttribute('attendances_count') > 0
                || (! in_array($session->date->toDateString(), $holidays, true) && $session->date->toDateString().' '.$session->ends_at <= now()->toDateTimeString()));
        $records = ActivityAttendance::whereIn('activity_session_id', $sessions->pluck('id'))->get()->groupBy('student_id');
        $lastDays = DailyStatus::whereIn('user_id', $students->where('student.status', '!=', 'aktif')->pluck('id'))->toBase()
            ->selectRaw('user_id, max(date) as last_day')->groupBy('user_id')->pluck('last_day', 'user_id');
        $lastDayOf = $students->mapWithKeys(fn (User $user) => [$user->student->id ?? 0 => isset($lastDays[$user->id]) ? substr((string) $lastDays[$user->id], 0, 10) : null]);

        return self::perStudent($students, function (int $studentId) use ($records, $sessions, $lastDayOf) {
            $mine = $records->get($studentId, collect());
            $last = $lastDayOf[$studentId];
            $counts = ['sesi' => $last ? $sessions->filter(fn (ActivitySession $session) => $session->date->toDateString() <= $last)->count() : $sessions->count()];
            foreach (['hadir', 'izin', 'sakit'] as $status) {
                $counts[$status] = $mine->where('status', $status)->count();
            }

            return [...$counts, 'alpa' => $counts['sesi'] - $counts['hadir'] - $counts['izin'] - $counts['sakit'],
                'persen_hadir' => self::percent($counts['hadir'], $counts['sesi'])];
        });
    }

    /**
     * Baris jumlah: angka dijumlahkan, persentase dihitung ulang dari jumlahnya (bukan rata-rata persentase).
     *
     * @param  array<int, array<string, int|float|string|null>>  $rows
     * @return array<string, int|float|string|null>
     */
    public static function total(array $rows): array
    {
        $first = $rows[0] ?? [];
        $sum = fn (string $key) => (int) array_sum(array_column($rows, $key));
        $total = [];
        foreach (array_keys($first) as $key) {
            $total[$key] = match (true) {
                $key === 'nama' => 'Jumlah',
                in_array($key, ['no', 'nip', 'nisn', 'kode'], true) => '',
                default => $sum($key),
            };
        }

        if (array_key_exists('persen_sholat', $first)) {
            $total['persen_sholat'] = self::percent($sum('hadir'), $sum('hadir') + $sum('tidak_sholat'));
        }
        if (array_key_exists('persen_hadir', $first)) {
            $total['persen_hadir'] = match (true) {
                array_key_exists('jam_kbm', $first) => self::percent($sum('jam_kbm') - $sum('tidak_hadir'), $sum('jam_kbm')),
                array_key_exists('sesi', $first) => self::percent($sum('hadir'), $sum('sesi')),
                default => self::percent($sum('hari_sekolah') - $sum('izin') - $sum('sakit') - $sum('alpa'), $sum('hari_sekolah')),
            };
        }

        return $total;
    }

    /** Persen satu desimal; tanpa data (mis. belum ada hari sekolah) kosong, bukan 0%. */
    public static function percent(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    /**
     * @param  Collection<int, User>  $students
     * @param  callable(int): array<string, int|float|null>  $counts
     * @return array<int, array<string, int|float|string|null>>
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
