<?php

use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\Panel\ActivityController;
use App\Http\Controllers\Panel\AttendanceAreaController;
use App\Http\Controllers\Panel\PeopleController;
use App\Http\Controllers\Panel\SchoolSettingsController;
use App\Http\Controllers\User\ActivityAttendanceController;
use App\Http\Controllers\User\AttendanceController;
use App\Http\Controllers\User\LeaveRequestController;
use App\Http\Controllers\User\PrayerAttendanceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::post('presensi', [AttendanceController::class, 'store'])
        ->middleware('throttle:10,1')->name('attendance.store');

    Route::get('presensi/{attendance}/foto', [AttendanceController::class, 'photo'])
        ->middleware('signed')->name('attendance.photo');

    Route::post('sholat', [PrayerAttendanceController::class, 'store'])
        ->middleware('throttle:10,1')->name('prayer-attendance.store');

    Route::post('kegiatan/sesi/{session}/presensi', [ActivityAttendanceController::class, 'store'])
        ->middleware('throttle:10,1')->name('activity-attendance.store');

    Route::put('koreksi/harian', [CorrectionController::class, 'daily'])->name('corrections.daily');
    Route::put('koreksi/kegiatan/{session}', [CorrectionController::class, 'activity'])->name('corrections.activity');

    Route::post('pengajuan', [LeaveRequestController::class, 'store'])
        ->middleware('throttle:10,1')->name('leave-requests.store');
    Route::put('pengajuan/{leave}/setujui', [LeaveRequestController::class, 'approve'])->name('leave-requests.approve');
    Route::put('pengajuan/{leave}/tolak', [LeaveRequestController::class, 'reject'])->name('leave-requests.reject');
    Route::get('pengajuan/{leave}/lampiran', [LeaveRequestController::class, 'attachment'])->name('leave-requests.attachment');

    Route::post('panel/kegiatan', [ActivityController::class, 'store'])->name('panel.activities.store');
    Route::put('panel/kegiatan/{activity}', [ActivityController::class, 'update'])->name('panel.activities.update');
    Route::put('panel/kegiatan/{activity}/anggota', [ActivityController::class, 'syncMembers'])->name('panel.activities.members');
    Route::post('panel/kegiatan/{activity}/sesi', [ActivityController::class, 'storeSession'])->name('panel.activities.sessions.store');

    Route::post('panel/orang/{kind}', [PeopleController::class, 'store'])->whereIn('kind', ['guru', 'pegawai', 'siswa'])->name('panel.people.store');
    Route::put('panel/orang/{user}', [PeopleController::class, 'update'])->name('panel.people.update');
    Route::put('panel/akun/{user}', [PeopleController::class, 'updateAccount'])->name('panel.accounts.update');
    Route::put('panel/akun/{user}/reset-sandi', [PeopleController::class, 'resetPassword'])->name('panel.accounts.reset-password');
    Route::delete('panel/akun/{user}/perangkat', [PeopleController::class, 'resetDevices'])->name('panel.accounts.reset-devices');

    Route::put('panel/pengaturan/hari-sekolah', [SchoolSettingsController::class, 'updateSchoolDays'])->name('panel.settings.school-days');
    Route::put('panel/pengaturan/waktu-sholat', [SchoolSettingsController::class, 'updatePrayerWindows'])->name('panel.settings.prayer-windows');
    Route::post('panel/kalender', [SchoolSettingsController::class, 'storeCalendarEvent'])->name('panel.calendar.store');
    Route::delete('panel/kalender/{event}', [SchoolSettingsController::class, 'destroyCalendarEvent'])->name('panel.calendar.destroy');

    Route::put('panel/area/base', [AttendanceAreaController::class, 'updateBase'])
        ->middleware('throttle:10,1')->name('panel.area.base');
    Route::put('panel/area/expansion', [AttendanceAreaController::class, 'updateExpansion'])
        ->middleware('throttle:10,1')->name('panel.area.expansion');
});

require __DIR__.'/settings.php';
