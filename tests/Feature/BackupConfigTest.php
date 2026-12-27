<?php

use Illuminate\Console\Scheduling\Schedule;
use Spatie\Backup\Config\Config;
use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;

it('configures the private r2 filesystem disk to throw errors', function () {
    $disk = config('filesystems.disks.r2');

    expect($disk)->toBeArray()
        ->and($disk['driver'])->toBe('s3')
        ->and($disk['throw'])->toBeTrue()
        ->and($disk)->not->toHaveKey('visibility');
});

it('uses a non-empty slugged backup name shared with monitoring', function () {
    $backupName = config('backup.backup.name');
    $monitorName = config('backup.monitor_backups.0.name');

    expect($backupName)->toBeString()
        ->not->toBeEmpty()
        ->not->toContain(' ')
        ->and($backupName)->toBe($monitorName);
});

it('includes only leave attachments, announcements, and card images from private storage', function () {
    $include = config('backup.backup.source.files.include');

    expect($include)->toBe([storage_path('app/private/leave-attachments'), storage_path('app/private/announcements'), storage_path('app/private/school')])
        ->and($include)->not->toContain(base_path())
        ->not->toContain(storage_path('app/private'))
        ->not->toContain(storage_path('app/private/selfies'))
        ->not->toContain(storage_path('app/private/avatars'))
        ->not->toContain(base_path('.env'))
        ->and(config('backup.backup.source.files.relative_path'))
        ->toBe(storage_path('app/private'));
});

it('targets only the r2 disk for backup destinations and monitoring', function () {
    expect(config('backup.backup.destination.disks'))->toBe(['r2'])
        ->and(config('backup.monitor_backups.0.disks'))->toBe(['r2']);
});

it('enables default archive encryption and backup verification', function () {
    expect(config('backup.backup.encryption'))->toBe('default')
        ->and(config('backup.backup.verify_backup'))->toBeTrue();
});

it('keeps rolling backups for 14 days without higher retention tiers', function () {
    $strategy = config('backup.cleanup.default_strategy');

    expect($strategy['keep_all_backups_for_days'])->toBe(14)
        ->and($strategy['keep_daily_backups_for_days'])->toBe(0)
        ->and($strategy['keep_weekly_backups_for_weeks'])->toBe(0)
        ->and($strategy['keep_monthly_backups_for_months'])->toBe(0)
        ->and($strategy['keep_yearly_backups_for_years'])->toBe(0);
});

it('notifies via mail only on failures and unhealthy backups and loads safely when recipient is empty', function () {
    $notifications = config('backup.notifications.notifications');

    expect($notifications[BackupHasFailedNotification::class])->toBe(['mail'])
        ->and($notifications[UnhealthyBackupWasFoundNotification::class])->toBe(['mail'])
        ->and($notifications[CleanupHasFailedNotification::class])->toBe(['mail'])
        ->and($notifications[BackupWasSuccessfulNotification::class])->toBe([])
        ->and($notifications[HealthyBackupWasFoundNotification::class])->toBe([])
        ->and($notifications[CleanupWasSuccessfulNotification::class])->toBe([])
        ->and(config('backup.notifications.mail.to'))->not->toBe('your@example.com');

    config(['backup.notifications.mail.to' => []]);
    app()->forgetInstance(Config::class);

    $backupConfig = Config::fromArray(config('backup'));
    app()->instance(Config::class, $backupConfig);

    expect($backupConfig->notifications->mail->to)->toBe([])
        ->and((new Notifiable)->routeNotificationForMail())->toBe([]);
});

it('enables single transaction dumps for mysql', function () {
    expect(config('database.connections.mysql.dump.useSingleTransaction'))->toBeTrue();
});

it('schedules daily WITA backup commands without overlapping and preserves selfie purge', function () {
    $events = collect(app(Schedule::class)->events());

    $findEvent = fn (string $signature) => $events->first(
        fn ($event) => str_contains((string) $event->command, $signature),
    );

    $backupRun = $findEvent('backup:run');
    $backupClean = $findEvent('backup:clean');
    $backupMonitor = $findEvent('backup:monitor');
    $purgeSelfies = $findEvent('presensi:hapus-swafoto');

    expect($backupRun)->not->toBeNull()
        ->and($backupRun->expression)->toBe('0 2 * * *')
        ->and($backupRun->withoutOverlapping)->toBeTrue()
        ->and($backupClean)->not->toBeNull()
        ->and($backupClean->expression)->toBe('30 2 * * *')
        ->and($backupClean->withoutOverlapping)->toBeTrue()
        ->and($backupMonitor)->not->toBeNull()
        ->and($backupMonitor->expression)->toBe('0 3 * * *')
        ->and($backupMonitor->withoutOverlapping)->toBeTrue()
        ->and($purgeSelfies)->not->toBeNull()
        ->and($purgeSelfies->expression)->toBe('0 1 * * *');
});
