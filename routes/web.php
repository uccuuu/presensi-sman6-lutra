<?php

use App\Http\Controllers\Panel\AttendanceAreaController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::put('panel/area/base', [AttendanceAreaController::class, 'updateBase'])
        ->middleware('throttle:10,1')->name('panel.area.base');
    Route::put('panel/area/expansion', [AttendanceAreaController::class, 'updateExpansion'])
        ->middleware('throttle:10,1')->name('panel.area.expansion');
});

require __DIR__.'/settings.php';
