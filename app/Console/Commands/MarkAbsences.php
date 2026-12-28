<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\DailyStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\SchoolCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Pada jam pulang, pengguna tanpa presensi mendapat status dari izin yang disetujui
 * atau Alpa otomatis (Tabel 3.3.1, FR-REQ-05). Aman dijalankan berulang.
 */
#[Signature('presensi:tandai-alpa {--tanggal= : Tanggal lampau (Y-m-d) yang dihitung ulang; kosong berarti hari ini}')]
#[Description('Tetapkan status izin, sakit, dinas luar, atau alpa bagi yang belum presensi setelah jam pulang')]
class MarkAbsences extends Command
{
    public function handle(): int
    {
        $now = $this->option('tanggal') ? CarbonImmutable::parse($this->option('tanggal'))->endOfDay() : now();
        $schoolDay = SchoolCalendar::schoolDay($now);

        if (! $schoolDay || $now->lt($now->setTimeFromTimeString($schoolDay->check_out_at))) {
            return self::SUCCESS;
        }

        $date = $now->toDateString();
        $leaves = LeaveRequest::approvedOn($date)
            ->whereIn('type', ['izin', 'sakit', 'dinas_luar'])
            ->pluck('type', 'user_id');

        $count = 0;
        User::role(Role::ATTENDEES)
            ->where('is_active', true)
            ->whereDate('created_at', '<=', $date)
            ->whereDoesntHave('dailyStatuses', fn ($query) => $query->whereDate('date', $date))
            ->select('id')
            ->chunkById(500, function ($users) use ($date, $leaves, &$count) {
                foreach ($users as $user) {
                    DailyStatus::create([
                        'user_id' => $user->id,
                        'date' => $date,
                        'status' => $leaves[$user->id] ?? 'alpa',
                        'missing_check_in' => true,
                        'missing_check_out' => true,
                    ]);
                    $count++;
                }
            });

        $this->info("{$count} status harian ditetapkan.");

        return self::SUCCESS;
    }
}
