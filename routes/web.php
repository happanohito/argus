<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');
    Route::get('/forgot-password', [PasswordResetController::class, 'requestLink'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])
        ->where('token', '[a-f0-9]{64}')->name('password.reset');
    Route::post('/reset-password/{token}', [PasswordResetController::class, 'update'])
        ->where('token', '[a-f0-9]{64}')->middleware('throttle:password-reset')->name('password.update');
});

Route::middleware(['auth', 'auth.session'])->group(function (): void {
    Route::get('/servers', [ServerController::class, 'index'])->name('servers.index');
    Route::get('/servers/{server}/monitoring', [MonitoringController::class, 'show'])->name('servers.monitoring.show');
    Route::get('/servers/{server}/monitoring/snapshot', [MonitoringController::class, 'snapshot'])->name('servers.monitoring.snapshot');

    Route::middleware('can:administer')->group(function (): void {
        Route::get('/', [AccountController::class, 'index'])->name('dashboard');
        Route::get('/accounts', fn () => to_route('dashboard'))->name('accounts.index');
        Route::resource('accounts', AccountController::class)->only(['create', 'store', 'edit', 'update']);
        Route::resource('servers', ServerController::class)->only(['create', 'store', 'edit', 'update']);
        Route::post('/servers/{server}/monitoring/token', [ServerController::class, 'issueMonitoringToken'])->name('servers.monitoring.token');
    });

    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
});
