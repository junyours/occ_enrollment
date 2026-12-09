<?php

use App\Http\Controllers\Admin\UserLogController;
use App\Http\Controllers\SeasonImageController;
use App\Http\Controllers\SuperAdmin\ActivityLogController;
use App\Http\Controllers\SuperAdmin\DriveFileController;
use App\Http\Controllers\SuperAdmin\SeasonController;
use App\Http\Controllers\SuperAdmin\SuperAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'SuperAdmin'])->group(function () {
    Route::get('/super-admin/activity-logs', [ActivityLogController::class, 'index'])->name('super-admin.activity-logs.index');
    Route::get('/super-admin/activity-logs/recent', [ActivityLogController::class, 'recent'])->name('super-admin.activity-logs.recent');
    Route::get('/super-admin/activity-logs/users', [ActivityLogController::class, 'users'])->name('super-admin.activity-logs.users');
    Route::get('/super-admin/activity-logs/users/{user}/logs', [ActivityLogController::class, 'userLogs'])
        ->whereNumber('user')->name('super-admin.activity-logs.user-logs');
    Route::get('/super-admin/activity-logs/{activityLog}', [ActivityLogController::class, 'show'])
        ->whereNumber('activityLog')->name('super-admin.activity-logs.show');

    Route::get('/users', [SuperAdminController::class, 'view'])->name('users');
    Route::post('/impersonate/{id}', [SuperAdminController::class, 'impersonate']);

    Route::get('/reset-credentials', [SuperAdminController::class, 'viewResetPassword'])->name('reset-credentials');
    Route::post('/super-admin/search-user', [SuperAdminController::class, 'searchUser'])->name('super-admin.search-user');
    Route::post('/super-admin/reset-user-credentials', [SuperAdminController::class, 'resetUserCredentials'])->name('super-admin.reset-user-credentials');
    Route::post('/super-admin/change-user-password', [SuperAdminController::class, 'changePassword'])->name('super-admin.change-user-password');

    Route::get('/activity-logs', [UserLogController::class, 'index'])->name('admin.logs.index');

    // Holiday and school seasons (Christmas, Teachers' Day...).
    Route::get('/super-admin/seasons', [SeasonController::class, 'index'])->name('super-admin.seasons.index');
    Route::post('/super-admin/seasons', [SeasonController::class, 'store'])->name('super-admin.seasons.store');
    Route::put('/super-admin/seasons/{season}', [SeasonController::class, 'update'])->whereNumber('season')->name('super-admin.seasons.update');
    Route::patch('/super-admin/seasons/{season}/publish', [SeasonController::class, 'publish'])->whereNumber('season')->name('super-admin.seasons.publish');
    Route::delete('/super-admin/seasons/{season}', [SeasonController::class, 'destroy'])->whereNumber('season')->name('super-admin.seasons.destroy');
});

Route::middleware(['auth'])->group(function () {
    Route::post('/stop-impersonate', [SuperAdminController::class, 'stopImpersonate'])->name('stop-impersonate');

    // A season's own pictures, for everyone signed in (seasons show on their pages).
    Route::get('/season-images/{file}', SeasonImageController::class)
        ->where('file', '[A-Za-z0-9]{20,64}\.(png|jpe?g|webp)')
        ->name('season-images.show');
});

Route::middleware(['auth', 'SuperAdmin'])->group(function () {
    Route::get('/drive', [DriveFileController::class, 'index'])->name('drive');
    Route::get('/drive/folders/{id}', [DriveFileController::class, 'folder'])->where('id', '[A-Za-z0-9_-]+');
    Route::get('/drive/files/{id}', [DriveFileController::class, 'show'])->where('id', '[A-Za-z0-9_-]+');
    Route::patch('/drive/files/{id}', [DriveFileController::class, 'rename'])->where('id', '[A-Za-z0-9_-]+');
    Route::delete('/drive/files/{id}', [DriveFileController::class, 'destroy'])->where('id', '[A-Za-z0-9_-]+');

    Route::post('/drive/folders', [DriveFileController::class, 'storeFolder']);
    Route::post('/drive/upload', [DriveFileController::class, 'upload']);
});
