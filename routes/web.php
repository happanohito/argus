<?php

use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\SessionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', function (Request $request) {
        return view('app', [
            'page' => 'dashboard',
            'props' => [
                'csrfToken' => csrf_token(),
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ],
        ]);
    })->name('dashboard');

    Route::resource('servers', ServerController::class)->only(['index', 'store', 'edit', 'update']);
    Route::get('/servers/{server}/monitoring', [MonitoringController::class, 'show'])->name('servers.monitoring.show');
    Route::get('/servers/{server}/monitoring/snapshot', [MonitoringController::class, 'snapshot'])->name('servers.monitoring.snapshot');
    Route::post('/servers/{server}/monitoring/token', [ServerController::class, 'issueMonitoringToken'])->name('servers.monitoring.token');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
});
