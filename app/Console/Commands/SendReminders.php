<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\ActivitySession;
use App\Models\DailyStatus;
use App\Models\PrayerAttendance;
use App\Models\PrayerWindow;
use App\Models\SchoolClass;
use App\Models\User;
use App\Notifications\Reminder;
use App\Support\SchoolCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Dijalankan tiap menit. Setiap pengingat dikirim sekali per hari berkat kunci cache,
 * sehingga aman bila penjadwal terlambat atau berjalan ulang.
 */
#[Signature('presensi:kirim-pengingat')]
#[Description('Kirim pengingat absen, sholat, sesi kegiatan, dan ringkasan harian wali kelas')]
class SendReminders extends Command
{
    private const CHECK_IN_LEAD_MINUTES = 15;

    private const DIGEST_DELAY_MINUTES = 30;

    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $date = $now->toDateString();
        $schoolDay = SchoolCalendar::schoolDay($now);

        if ($schoolDay) {
            $checkIn = $now->setTimeFromTimeString($schoolDay->check_in_at);
            $checkOut = $now->setTimeFromTimeString($schoolDay->check_out_at);

            if ($now->between($checkIn->subMinutes(self::CHECK_IN_LEAD_MINUTES), $checkIn) && $this->once("masuk:{$date}")) {
                $this->send($this->attendees()->whereDoesntHave('attendances', fn ($q) => $q->whereDate('date', $date)->where('type', 'masuk')),
                    'Jangan lupa absen masuk', 'Batas absen masuk hari ini pukul '.$checkIn->format('H:i').'.', '/presensi');
            }

            if ($now->between($checkOut, $checkOut->addMinutes(self::DIGEST_DELAY_MINUTES)) && $this->once("pulang:{$date}")) {
                $this->send($this->attendees()
                    ->whereHas('attendances', fn ($q) => $q->whereDate('date', $date)->where('type', 'masuk'))
                    ->whereDoesntHave('attendances', fn ($q) => $q->whereDate('date', $date)->where('type', 'pulang')),
                    'Waktunya absen pulang', 'Jam pulang hari ini pukul '.$checkOut->format('H:i').'.', '/presensi');
            }

            if ($now->gte($checkOut->addMinutes(self::DIGEST_DELAY_MINUTES)) && $this->once("ringkasan-wali:{$date}")) {
                $this->homeroomDigest($date);
            }

            $this->prayerWindows($now);
        }

        $this->activitySessions($now);

        return self::SUCCESS;
    }

    private function once(string $key): bool
    {
        return Cache::add("pengingat:{$key}", true, now()->addDays(2));
    }

    /** @return Builder<User> */
    private function attendees(): Builder
    {
        $date = today()->toDateString();

        return User::role([Role::Guru->value, Role::WaliKelas->value, Role::Pegawai->value, Role::Siswa->value])
            ->where('is_active', true)
            ->whereDoesntHave('leaveRequests', fn ($q) => $q->where('status', 'disetujui')
                ->whereIn('type', ['izin', 'sakit', 'dinas_luar'])
                ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date));
    }

    /** @param  Builder<User>  $recipients */
    private function send(Builder $recipients, string $title, string $body, string $url): void
    {
        $recipients->chunkById(500, fn ($users) => Notification::send($users, new Reminder($title, $body, $url)));
    }

    /** Siswa diingatkan saat rentang sholat dibuka; Jumat untuk siswa laki-laki, Dzuhur untuk lainnya. */
    private function prayerWindows(CarbonImmutable $now): void
    {
        $labels = ['dhuha' => 'Dhuha', 'dzuhur' => 'Dzuhur', 'jumat' => 'Jumat', 'ashar' => 'Ashar'];

        foreach (PrayerWindow::all() as $window) {
            if ($window->type === 'jumat' && ! $now->isFriday()) {
                continue;
            }
            $start = $now->setTimeFromTimeString($window->starts_at);
            if (! $now->between($start, $now->setTimeFromTimeString($window->ends_at)) || ! $this->once("sholat-{$window->type}:{$now->toDateString()}")) {
                continue;
            }

            $gender = match (true) {
                $window->type === 'jumat' => 'L',
                $window->type === 'dzuhur' && $now->isFriday() => 'P',
                default => null,
            };
            $students = User::where('is_active', true)->whereHas('student', fn ($q) => $q->where('status', 'aktif')
                ->when($gender, fn ($q) => $q->where('gender', $gender)));

            $this->send($students, "Sholat {$labels[$window->type]} dibuka", 'Absen sholat sampai pukul '.substr($window->ends_at, 0, 5).'.', '/sholat');
        }
    }

    private function activitySessions(CarbonImmutable $now): void
    {
        ActivitySession::with('activity')->whereDate('date', $now->toDateString())->get()
            ->filter(fn (ActivitySession $session) => $now->between($now->setTimeFromTimeString($session->starts_at), $now->setTimeFromTimeString($session->ends_at)))
            ->each(function (ActivitySession $session) {
                if (! $this->once("sesi:{$session->id}")) {
                    return;
                }
                $members = User::where('is_active', true)->whereHas('student', fn ($q) => $q->where('status', 'aktif')
                    ->whereHas('activities', fn ($a) => $a->whereKey($session->activity_id)));
                $this->send($members, "Sesi {$session->activity->name} dibuka", 'Absen kegiatan sampai pukul '.substr($session->ends_at, 0, 5).'.', '/kegiatan');
            });
    }

    /** Wali kelas menerima satu ringkasan: siswa alpa dan jumlah tidak sholat hari ini. */
    private function homeroomDigest(string $date): void
    {
        SchoolClass::whereNotNull('homeroom_teacher_id')
            ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
            ->with('homeroomTeacher.user')
            ->get()
            ->each(function (SchoolClass $class) use ($date) {
                $studentUserIds = $class->students()->where('status', 'aktif')->pluck('user_id');
                $absent = DailyStatus::whereDate('date', $date)->where('status', 'alpa')->whereIn('user_id', $studentUserIds)
                    ->with('user:id,name')->get()->map(fn (DailyStatus $status) => $status->user->name ?? '');
                $missedPrayers = PrayerAttendance::whereDate('date', $date)->where('status', 'tidak_sholat')
                    ->whereIn('student_id', $class->students()->select('id'))->count();
                $homeroom = $class->homeroomTeacher?->user;

                if ($homeroom && ($absent->isNotEmpty() || $missedPrayers > 0)) {
                    $homeroom->notify(new Reminder(
                        "Ringkasan kelas {$class->name} hari ini",
                        trim(($absent->isNotEmpty() ? "Alpa: {$absent->implode(', ')}. " : '').($missedPrayers > 0 ? "Tidak sholat: {$missedPrayers} catatan." : '')),
                        '/kelas',
                    ));
                }
            });
    }
}
