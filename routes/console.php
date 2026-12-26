<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('presensi:tandai-alpa')->everyFiveMinutes()->withoutOverlapping(); // perintah sendiri memeriksa hari sekolah dan jam pulang
Schedule::command('presensi:hapus-swafoto')->dailyAt('01:00');
Schedule::command('presensi:tandai-tidak-sholat')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('presensi:kirim-pengingat')->everyMinute()->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('backup:clean')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('03:00')->withoutOverlapping();
