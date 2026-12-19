<?php

namespace App\Console\Commands;

use App\Models\PrayerWindow;
use App\Models\Student;
use App\Support\SchoolCalendar;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Siswa laki-laki yang tidak absen dalam rentang waktu sholat ditandai Tidak sholat (FR-PRAY-04). */
#[Signature('presensi:tandai-tidak-sholat')]
#[Description('Tandai Tidak sholat bagi siswa laki-laki setelah rentang waktu sholat berakhir')]
class MarkMissedPrayers extends Command
{
    public function handle(): int
    {
        $now = now();
        if (! SchoolCalendar::schoolDay($now)) {
            return self::SUCCESS;
        }

        $date = $now->toDateString();
        $types = $now->isFriday() ? ['dhuha', 'jumat', 'ashar'] : ['dhuha', 'dzuhur', 'ashar'];
        $count = 0;

        foreach (PrayerWindow::whereIn('type', $types)->get() as $window) {
            if ($now->lt($now->setTimeFromTimeString($window->ends_at))) {
                continue;
            }

            Student::where('gender', 'L')->where('status', 'aktif')
                ->whereHas('user', fn ($query) => $query->where('is_active', true))
                ->whereDoesntHave('prayerAttendances', fn ($query) => $query->whereDate('date', $date)->where('type', $window->type))
                ->chunkById(500, function ($students) use ($date, $window, &$count) {
                    foreach ($students as $student) {
                        $student->prayerAttendances()->create(['date' => $date, 'type' => $window->type, 'status' => 'tidak_sholat']);
                        $count++;
                    }
                });
        }

        $this->info("{$count} tanda Tidak sholat ditetapkan.");

        return self::SUCCESS;
    }
}
