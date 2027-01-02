<?php

use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Panel\ActivityController;
use App\Http\Controllers\Panel\ActivityLogController;
use App\Http\Controllers\Panel\AdminAccountController;
use App\Http\Controllers\Panel\AnnouncementController as PanelAnnouncementController;
use App\Http\Controllers\Panel\ApprovalController;
use App\Http\Controllers\Panel\AttendanceAreaController;
use App\Http\Controllers\Panel\CardImageController;
use App\Http\Controllers\Panel\ClassController;
use App\Http\Controllers\Panel\JournalController as PanelJournalController;
use App\Http\Controllers\Panel\MyActivityController;
use App\Http\Controllers\Panel\PeopleController;
use App\Http\Controllers\Panel\PeopleImportController;
use App\Http\Controllers\Panel\PromotionController;
use App\Http\Controllers\Panel\ReportController;
use App\Http\Controllers\Panel\ScheduleImportController;
use App\Http\Controllers\Panel\SchoolSettingsController;
use App\Http\Controllers\Panel\StudentAccountController;
use App\Http\Controllers\User\ActivityAttendanceController;
use App\Http\Controllers\User\AnnouncementController;
use App\Http\Controllers\User\AppPageController;
use App\Http\Controllers\User\AttendanceController;
use App\Http\Controllers\User\JournalController;
use App\Http\Controllers\User\LeaveRequestController;
use App\Http\Controllers\User\PrayerAttendanceController;
use App\Http\Controllers\User\ProfilePhotoController;
use App\Http\Controllers\User\PushSubscriptionController;
use App\Http\Controllers\User\TeacherPageController;
use Illuminate\Support\Facades\Route;

// Aplikasi PWA tanpa halaman sambutan: langsung ke beranda atau halaman masuk.
Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::controller(AppPageController::class)->group(function () {
        Route::get('beranda', 'home')->name('beranda');
        Route::get('presensi', 'attendance')->name('attendance.index');
        Route::get('sholat', 'prayers')->name('prayers.index');
        Route::get('kegiatan', 'activities')->name('activities.index');
        Route::get('riwayat', 'history')->name('history');
        Route::get('jadwal', 'schedule')->name('schedule');
        Route::get('pengumuman', 'announcements')->name('announcements.index');
        Route::get('notifikasi', 'notifications')->name('notifications.index');
        Route::get('pengajuan', 'leaveRequests')->name('leave-requests.index');
        Route::get('pengajuan/buat', 'createLeaveRequest')->name('leave-requests.create');
        Route::get('pengajuan/{leave}/ubah', 'editLeaveRequest')->name('leave-requests.edit');
        Route::get('profil', 'profile')->name('profil');
        Route::get('profil/kata-sandi', 'password')->name('profil.password');
        Route::get('panduan', 'guide')->name('guide');
    });

    Route::controller(TeacherPageController::class)->group(function () {
        Route::get('jurnal', 'journals')->name('journals.index');
        Route::get('kelas', 'homeroom')->name('homeroom');
        Route::get('kelas/pengajuan', 'approvals')->name('homeroom.approvals');
        Route::get('kelas/swafoto', 'selfies')->name('homeroom.selfies');
        Route::get('kelas/rekap', 'recap')->name('homeroom.recap');
        Route::get('kelas/koreksi', 'correction')->name('homeroom.correction');
        Route::get('kelas/pengumuman', 'classAnnouncement')->name('homeroom.announcement');
        Route::get('kelas/kenaikan', 'promotion')->name('homeroom.promotion');
        Route::get('kelas/{class}/kehadiran', 'classAttendance')->name('classes.attendance');
    });

    Route::post('profil/foto', [ProfilePhotoController::class, 'update'])->middleware('throttle:10,1')->name('profil.photo.update');
    Route::delete('profil/foto', [ProfilePhotoController::class, 'destroy'])->name('profil.photo.destroy');
    Route::get('pengguna/{user}/foto', [ProfilePhotoController::class, 'show'])->name('users.photo');

    Route::post('push', [PushSubscriptionController::class, 'store'])->middleware('throttle:10,1')->name('push.store');
    Route::delete('push', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');

    Route::post('jurnal', [JournalController::class, 'store'])->name('journals.store');
    Route::put('jurnal/{journal}', [JournalController::class, 'update'])->name('journals.update');
    Route::delete('jurnal/{journal}', [JournalController::class, 'destroy'])->name('journals.destroy');
    Route::post('pengumuman', [AnnouncementController::class, 'store'])->middleware('throttle:10,1')->name('announcements.store');
    Route::get('pengumuman/buat', [PanelAnnouncementController::class, 'create'])->name('announcements.create');
    Route::get('pengumuman/{announcement}/gambar', [AnnouncementController::class, 'image'])->name('announcements.image');
    Route::put('pengumuman/{announcement}', [AnnouncementController::class, 'update'])->middleware('throttle:10,1')->name('announcements.update');
    Route::delete('pengumuman/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

    Route::post('presensi', [AttendanceController::class, 'store'])
        ->middleware('throttle:10,1')->name('attendance.store');

    Route::get('presensi/{attendance}/foto', [AttendanceController::class, 'photo'])
        ->middleware('signed')->name('attendance.photo');

    Route::get('sholat/{prayer}/foto', [PrayerAttendanceController::class, 'photo'])
        ->middleware('signed')->name('prayer-attendance.photo');

    Route::post('sholat', [PrayerAttendanceController::class, 'store'])
        ->middleware('throttle:10,1')->name('prayer-attendance.store');

    Route::post('kegiatan/sesi/{session}/presensi', [ActivityAttendanceController::class, 'store'])
        ->middleware('throttle:10,1')->name('activity-attendance.store');

    Route::put('koreksi/sholat', [CorrectionController::class, 'prayer'])->name('corrections.prayer');
    Route::put('koreksi/harian', [CorrectionController::class, 'daily'])->name('corrections.daily');
    Route::put('koreksi/kegiatan/{session}', [CorrectionController::class, 'activity'])->name('corrections.activity');

    Route::post('pengajuan', [LeaveRequestController::class, 'store'])
        ->middleware('throttle:10,1')->name('leave-requests.store');
    Route::put('pengajuan/{leave}', [LeaveRequestController::class, 'update'])->middleware('throttle:10,1')->name('leave-requests.update');
    Route::delete('pengajuan/{leave}', [LeaveRequestController::class, 'destroy'])->name('leave-requests.destroy');
    Route::put('pengajuan/{leave}/setujui', [LeaveRequestController::class, 'approve'])->name('leave-requests.approve');
    Route::put('pengajuan/{leave}/pengganti', [LeaveRequestController::class, 'substitute'])->name('leave-requests.substitute');
    Route::put('pengajuan/{leave}/tolak', [LeaveRequestController::class, 'reject'])->name('leave-requests.reject');
    Route::get('pengajuan/{leave}/lampiran', [LeaveRequestController::class, 'attachment'])->name('leave-requests.attachment');

    Route::get('panel/pengumuman', [PanelAnnouncementController::class, 'index'])->name('panel.announcements.index');
    Route::get('panel/riwayat-aktivitas', [ActivityLogController::class, 'index'])->name('panel.activity-log.index');
    Route::get('panel/jurnal', [PanelJournalController::class, 'index'])->name('panel.journals.index');
    Route::get('panel/persetujuan', [ApprovalController::class, 'index'])->name('panel.approvals.index');
    Route::get('panel/kegiatan-saya', [MyActivityController::class, 'index'])->name('panel.my-activities.index');
    Route::get('panel/kegiatan', [ActivityController::class, 'index'])->name('panel.activities.index');
    Route::post('panel/kegiatan', [ActivityController::class, 'store'])->name('panel.activities.store');
    Route::put('panel/kegiatan/{activity}', [ActivityController::class, 'update'])->name('panel.activities.update');
    Route::put('panel/kegiatan/{activity}/anggota', [ActivityController::class, 'syncMembers'])->name('panel.activities.members');
    Route::delete('panel/kegiatan/{activity}', [ActivityController::class, 'destroy'])->name('panel.activities.destroy');
    Route::delete('panel/kegiatan/sesi/{session}', [ActivityController::class, 'destroySession'])->name('panel.activities.sessions.destroy');
    Route::post('panel/kegiatan/{activity}/sesi', [ActivityController::class, 'storeSession'])->name('panel.activities.sessions.store');

    Route::get('panel/guru', [PeopleController::class, 'staff'])->name('panel.staff.index');
    Route::get('panel/siswa', [PeopleController::class, 'students'])->name('panel.students.index');
    Route::get('panel/siswa/akun', [StudentAccountController::class, 'download'])->middleware('throttle:10,1')->name('panel.students.accounts');
    Route::post('panel/orang/{kind}', [PeopleController::class, 'store'])->whereIn('kind', ['guru', 'pegawai', 'siswa', 'pembina'])->name('panel.people.store');
    Route::get('panel/impor/{kind}/templat', [PeopleImportController::class, 'template'])->whereIn('kind', ['guru', 'pegawai', 'siswa'])->name('panel.import.template');
    Route::post('panel/impor/{kind}', [PeopleImportController::class, 'store'])->whereIn('kind', ['guru', 'pegawai', 'siswa'])->middleware('throttle:10,1')->name('panel.import.store');
    Route::put('panel/orang/{user}', [PeopleController::class, 'update'])->name('panel.people.update');
    Route::get('panel/akun-admin', [AdminAccountController::class, 'index'])->name('panel.admins.index');
    Route::post('panel/akun-admin', [AdminAccountController::class, 'store'])->name('panel.admins.store');
    Route::put('panel/akun-admin/{user}/nama', [AdminAccountController::class, 'rename'])->name('panel.admins.rename');
    Route::put('panel/akun-admin/{user}/peran', [AdminAccountController::class, 'updateRole'])->name('panel.admins.role');
    Route::put('panel/akun/{user}', [PeopleController::class, 'updateAccount'])->name('panel.accounts.update');
    Route::delete('panel/akun/{user}', [PeopleController::class, 'destroy'])->name('panel.accounts.destroy');
    Route::put('panel/akun/{user}/reset-sandi', [PeopleController::class, 'resetPassword'])->name('panel.accounts.reset-password');
    Route::post('panel/akun/{user}/sandi-awal', [PeopleController::class, 'showPassword'])->middleware('throttle:20,1')->name('panel.accounts.show-password');
    Route::delete('panel/akun/{user}/perangkat', [PeopleController::class, 'resetDevices'])->name('panel.accounts.reset-devices');
    Route::delete('panel/akun/{user}/perangkat/{device}', [PeopleController::class, 'destroyDevice'])->whereNumber('device')->name('panel.accounts.destroy-device');

    Route::get('panel/rekap', [ReportController::class, 'index'])->name('panel.reports.index');
    Route::get('panel/rekap/presensi', [ReportController::class, 'attendance'])->middleware('throttle:20,1')->name('panel.reports.attendance');

    Route::post('panel/tahun-ajaran', [ClassController::class, 'storeYear'])->name('panel.years.store');
    Route::put('panel/tahun-ajaran/{year}', [ClassController::class, 'updateYear'])->name('panel.years.update');
    Route::put('panel/tahun-ajaran/{year}/aktifkan', [ClassController::class, 'activateYear'])->name('panel.years.activate');
    Route::post('panel/tahun-ajaran/{year}/salin-kelas', [ClassController::class, 'copyClasses'])->name('panel.years.copy-classes');
    Route::delete('panel/tahun-ajaran/{year}', [ClassController::class, 'destroyYear'])->name('panel.years.destroy');
    Route::get('panel/kelas/templat', [ClassController::class, 'classTemplate'])->name('panel.classes.template');
    Route::post('panel/kelas/impor', [ClassController::class, 'importClasses'])->middleware('throttle:10,1')->name('panel.classes.import');
    Route::post('panel/kelas', [ClassController::class, 'storeClass'])->name('panel.classes.store');
    Route::put('panel/kelas/{class}', [ClassController::class, 'updateClass'])->name('panel.classes.update');
    Route::delete('panel/kelas/{class}', [ClassController::class, 'destroyClass'])->name('panel.classes.destroy');
    Route::post('panel/mapel', [ClassController::class, 'storeSubject'])->name('panel.subjects.store');
    Route::put('panel/mapel/{subject}', [ClassController::class, 'updateSubject'])->name('panel.subjects.update');
    Route::delete('panel/mapel/{subject}', [ClassController::class, 'destroySubject'])->name('panel.subjects.destroy');
    Route::get('panel/kenaikan-kelas', [PromotionController::class, 'index'])->name('panel.promotions.index');
    Route::post('panel/kenaikan-kelas', [PromotionController::class, 'open'])->name('panel.promotions.open');
    Route::delete('panel/kenaikan-kelas', [PromotionController::class, 'cancel'])->name('panel.promotions.cancel');
    Route::post('panel/kenaikan-kelas/proses', [PromotionController::class, 'process'])->name('panel.promotions.process');
    Route::get('panel/kenaikan-kelas/{promotionClass}', [PromotionController::class, 'edit'])->name('panel.promotions.edit');
    Route::put('panel/kenaikan-kelas/{promotionClass}/buka', [PromotionController::class, 'reopen'])->name('panel.promotions.reopen');
    Route::put('kenaikan-kelas/{promotionClass}', [PromotionController::class, 'decide'])->name('promotions.decide');
    Route::get('panel/jadwal', [ClassController::class, 'schedules'])->name('panel.schedules.index');
    Route::get('panel/jadwal/templat', [ScheduleImportController::class, 'template'])->name('panel.schedules.template');
    Route::post('panel/jadwal/impor', [ScheduleImportController::class, 'store'])->middleware('throttle:10,1')->name('panel.schedules.import');
    Route::post('panel/kelas/{class}/jadwal', [ClassController::class, 'storeSchedule'])->name('panel.schedules.store');
    Route::put('panel/jadwal/{schedule}', [ClassController::class, 'updateSchedule'])->name('panel.schedules.update');
    Route::delete('panel/jadwal/{schedule}', [ClassController::class, 'destroySchedule'])->name('panel.schedules.destroy');

    Route::get('panel/pengaturan', [SchoolSettingsController::class, 'index'])->name('panel.settings.index');
    Route::put('panel/pengaturan/hari-sekolah', [SchoolSettingsController::class, 'updateSchoolDays'])->name('panel.settings.school-days');
    Route::put('panel/pengaturan/kartu-pelajar', [SchoolSettingsController::class, 'updateCard'])->name('panel.settings.card');
    Route::post('panel/pengaturan/kartu-pelajar/{part}', [CardImageController::class, 'store'])->whereIn('part', ['ttd', 'stempel'])->middleware('throttle:10,1')->name('panel.settings.card-image.store');
    Route::delete('panel/pengaturan/kartu-pelajar/{part}', [CardImageController::class, 'destroy'])->whereIn('part', ['ttd', 'stempel'])->name('panel.settings.card-image.destroy');
    Route::get('kartu-pelajar/{part}', [CardImageController::class, 'show'])->whereIn('part', ['ttd', 'stempel'])->name('school-card.image');
    Route::put('panel/pengaturan/waktu-sholat', [SchoolSettingsController::class, 'updatePrayerWindows'])->name('panel.settings.prayer-windows');
    Route::put('panel/pengaturan/kode-qr', [SchoolSettingsController::class, 'updateQrCode'])->name('panel.settings.qr-code.update');
    Route::delete('panel/pengaturan/kode-qr', [SchoolSettingsController::class, 'destroyQrCode'])->name('panel.settings.qr-code.destroy');
    Route::get('panel/kalender', [SchoolSettingsController::class, 'calendar'])->name('panel.calendar.index');
    Route::post('panel/kalender', [SchoolSettingsController::class, 'storeCalendarEvent'])->name('panel.calendar.store');
    Route::delete('panel/kalender/{event}', [SchoolSettingsController::class, 'destroyCalendarEvent'])->name('panel.calendar.destroy');

    Route::get('panel/area', [AttendanceAreaController::class, 'index'])->name('panel.area.index');
    Route::get('panel/area/gambar', [AttendanceAreaController::class, 'draw'])->name('panel.area.draw');
    Route::put('panel/area/base', [AttendanceAreaController::class, 'updateBase'])
        ->middleware('throttle:10,1')->name('panel.area.base');
    Route::put('panel/area/expansion', [AttendanceAreaController::class, 'updateExpansion'])
        ->middleware('throttle:10,1')->name('panel.area.expansion');
});

require __DIR__.'/settings.php';
