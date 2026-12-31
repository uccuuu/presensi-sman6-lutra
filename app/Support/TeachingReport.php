<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\DailyStatus;
use App\Models\Journal;
use App\Models\Schedule;
use App\Models\SchoolDay;
use App\Models\Teacher;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Kehadiran guru dalam KBM, per jam pelajaran, dengan kolom yang sama seperti sheet R-HD milik Waka kurikulum:
 * T (terlambat masuk atau meninggalkan KBM lebih awal), S, I/D, dan A.
 *
 * Satu jam pelajaran terjadwal dihitung hadir bila guru mengisi jurnal mengajar untuk kelas, tanggal, dan jam itu
 * (keputusan kepala sekolah). Hadir dihitung T bila presensi masuk hari itu sesudah jam pelajaran mulai, atau
 * presensi pulang sebelum jam pelajaran selesai. Tanpa jurnal: sakit = S, izin atau dinas luar = I/D, selain itu A.
 */
class TeachingReport
{
    /** Kolom sesudah no, nama, dan kode. */
    public const COLUMNS = ['jam_kbm', 'terlambat', 'sakit', 'izin_dinas', 'alpa', 'tidak_hadir', 'persen_hadir'];

    public const LABELS = [
        'kode' => 'Kode', 'jam_kbm' => 'Jam KBM', 'terlambat' => 'T', 'sakit' => 'S',
        'izin_dinas' => 'I/D', 'alpa' => 'A', 'tidak_hadir' => 'Jumlah S+I+A', 'persen_hadir' => '% Kehadiran',
    ];

    /**
     * Hari sekolah dalam rentang, sampai hari ini: hari aktif di Pengaturan sekolah, dikurangi libur dan cuti bersama.
     *
     * @return list<CarbonImmutable>
     */
    public static function schoolDays(CarbonInterface $from, CarbonInterface $to): array
    {
        $end = min(CarbonImmutable::parse($to)->startOfDay(), CarbonImmutable::today());
        $start = CarbonImmutable::parse($from)->startOfDay();
        if ($start > $end) {
            return [];
        }
        $active = SchoolDay::where('is_active', true)->pluck('day')->all();
        $holidays = CalendarEvent::holidays()->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()->map(fn (CalendarEvent $event) => $event->date->toDateString())->all();

        $days = [];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            if (in_array($date->isoWeekday(), $active, true) && ! in_array($date->toDateString(), $holidays, true)) {
                $days[] = $date;
            }
        }

        return $days;
    }

    /** Banyak minggu yang memuat paling sedikit satu hari sekolah: "masa KBM" di sheet R-HD. */
    public static function weeks(CarbonInterface $from, CarbonInterface $to): int
    {
        return collect(self::schoolDays($from, $to))->map(fn (CarbonImmutable $date) => $date->format('o-W'))->unique()->count();
    }

    /**
     * @param  Collection<int, Teacher>  $teachers  dengan relasi user
     * @return array<int, array{jam_kbm: int, terlambat: int, sakit: int, izin_dinas: int, alpa: int}> per id guru
     */
    public static function counts(Collection $teachers, CarbonInterface $from, CarbonInterface $to): array
    {
        $counts = $teachers->mapWithKeys(fn (Teacher $teacher) => [$teacher->id => ['jam_kbm' => 0, 'terlambat' => 0, 'sakit' => 0, 'izin_dinas' => 0, 'alpa' => 0]])->all();
        $days = self::schoolDays($from, $to);
        if ($days === [] || $counts === []) {
            return $counts;
        }
        $range = [$days[0]->toDateString(), end($days)->toDateString()];
        $userOf = $teachers->pluck('user_id', 'id');

        $schedules = Schedule::inActiveYear()->whereIn('teacher_id', array_keys($counts))->get()->groupBy('day');
        $journals = Journal::whereIn('teacher_id', array_keys($counts))->whereBetween('date', $range)->get()
            ->mapWithKeys(fn (Journal $journal) => ["{$journal->teacher_id}|{$journal->school_class_id}|{$journal->date->toDateString()}|{$journal->period}" => true]);
        $statuses = DailyStatus::whereIn('user_id', $userOf->values())->whereBetween('date', $range)->get()
            ->mapWithKeys(fn (DailyStatus $status) => ["{$status->user_id}|{$status->date->toDateString()}" => $status->status]);
        $checks = Attendance::whereIn('user_id', $userOf->values())->whereBetween('date', $range)->orderBy('recorded_at')->get()
            ->groupBy(fn (Attendance $attendance) => "{$attendance->user_id}|{$attendance->date->toDateString()}");

        $specialHours = CalendarEvent::where('type', CalendarEvent::SPECIAL_HOURS)->whereBetween('date', $range)->get()->keyBy(fn (CalendarEvent $event) => $event->date->toDateString());

        $now = CarbonImmutable::now();
        foreach ($days as $date) {
            $day = $date->toDateString();
            foreach ($schedules->get($date->isoWeekday(), []) as $schedule) {
                $starts = $schedule->starts_at ? CarbonImmutable::parse("{$day} {$schedule->starts_at}") : null;
                $ends = $schedule->ends_at ? CarbonImmutable::parse("{$day} {$schedule->ends_at}") : null;
                $taught = $journals->has("{$schedule->teacher_id}|{$schedule->school_class_id}|{$day}|{$schedule->period}");
                if ($hours = $specialHours->get($day)) {
                    // Pelajaran di luar jam khusus tidak ditagih, kecuali memang diajar (mis. jam yang dipendekkan saat Ramadan).
                    $opens = CarbonImmutable::parse("{$day} {$hours->check_in_at}");
                    $closes = CarbonImmutable::parse("{$day} {$hours->check_out_at}");
                    if (! $taught && (($starts && $starts >= $closes) || ($ends && $ends <= $opens))) {
                        continue;
                    }
                    $starts = $starts?->max($opens);
                    $ends = $ends?->min($closes);
                }
                if ($date->isToday() && ($ends === null || $ends > $now)) {
                    continue; // jam pelajaran hari ini yang belum selesai belum bisa dinilai
                }
                $user = $userOf[$schedule->teacher_id];
                $count = &$counts[$schedule->teacher_id];
                $count['jam_kbm']++;
                if ($taught) {
                    $mine = $checks->get("{$user}|{$day}", collect());
                    $in = $mine->firstWhere('type', 'masuk')?->recorded_at;
                    $out = $mine->where('type', 'pulang')->last()?->recorded_at;
                    if (($starts && $in && $in > $starts) || ($ends && $out && $out < $ends)) {
                        $count['terlambat']++;
                    }
                } else {
                    $key = match ($statuses->get("{$user}|{$day}")) {
                        'sakit' => 'sakit',
                        'izin', 'dinas_luar' => 'izin_dinas',
                        default => 'alpa',
                    };
                    $count[$key]++;
                }
                unset($count);
            }
        }

        return $counts;
    }

    /**
     * Baris rekap di layar dan di unduhan biasa.
     *
     * @param  Collection<int, Teacher>  $teachers  dengan relasi user, sudah urut
     * @return array<int, array<string, int|float|string|null>>
     */
    public static function rows(Collection $teachers, CarbonInterface $from, CarbonInterface $to): array
    {
        $counts = self::counts($teachers, $from, $to);

        return $teachers->values()->map(function (Teacher $teacher, int $index) use ($counts) {
            $count = $counts[$teacher->id];
            $absent = $count['sakit'] + $count['izin_dinas'] + $count['alpa'];

            return ['no' => $index + 1, 'nama' => $teacher->user->name ?? '', 'kode' => $teacher->code === null ? '' : (string) $teacher->code,
                ...$count, 'tidak_hadir' => $absent, 'persen_hadir' => AttendanceReport::percent($count['jam_kbm'] - $absent, $count['jam_kbm'])];
        })->values()->all();
    }
}
