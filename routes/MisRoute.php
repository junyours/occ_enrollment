<?php

use App\Http\Controllers\Mis\MisController;
use App\Http\Controllers\Mis\OAuthAppController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'maintenance', 'mis'])->group(function () {
    Route::get('/mis-users', [MisController::class, 'users'])->name('mis-users');
    Route::post('/mis/users', [MisController::class, 'store'])->name('mis-users.store');
    Route::put('/mis/users/{id}', [MisController::class, 'update'])->name('mis-users.update');
    Route::post('/mis/users/{id}/temporary-password', [MisController::class, 'temporaryPassword'])->name('mis-users.temporary-password');
    Route::patch('/mis/users/{id}/sign-in', [MisController::class, 'signIn'])->name('mis-users.sign-in');
    Route::get('/mis/users/{id}/role', [MisController::class, 'role'])->name('mis-users.role');
    Route::put('/mis/users/{id}/role', [MisController::class, 'changeRole'])->name('mis-users.role.change');

    // "Continue with SIS-OCC": school apps that sign people in through the SIS.
    Route::prefix('mis/connected-apps')->name('mis.oauth-apps.')->controller(OAuthAppController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{client}', 'show')->name('show');
        Route::put('/{client}', 'update')->name('update');
        Route::post('/{client}/secret', 'rotateSecret')->name('secret');
        Route::put('/{client}/status', 'updateStatus')->name('status');
        Route::post('/{client}/maintainers', 'addMaintainer')->name('maintainers.store');
        Route::delete('/{client}/maintainers/{user}', 'removeMaintainer')->name('maintainers.destroy');
    });
});
