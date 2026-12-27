<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\ActivityAttendance;
use App\Models\Attendance;
use App\Models\PrayerAttendance;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Swafoto disimpan satu semester; data presensi tetap ada (FR-PHOTO-05, retensi 7.2). */
#[Signature('presensi:hapus-swafoto')]
#[Description('Hapus berkas swafoto dari semester sebelum semester aktif')]
class PurgeSelfies extends Command
{
    public function handle(): int
    {
        $start = AcademicYear::where('is_active', true)->value('starts_on');
        if (! $start) {
            $this->warn('Tidak ada tahun ajaran/semester aktif, tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $count = 0;
        foreach ([Attendance::class => 'date', PrayerAttendance::class => 'date', ActivityAttendance::class => 'recorded_at'] as $model => $column) {
            $model::whereNotNull('photo_path')->whereDate($column, '<', $start)
                ->chunkById(500, function ($records) use (&$count) {
                    foreach ($records as $record) {
                        Storage::disk('local')->delete($record->photo_path);
                        $record->forceFill(['photo_path' => null])->save();
                        $count++;
                    }
                });
        }

        $this->info("{$count} swafoto dihapus.");

        return self::SUCCESS;
    }
}
