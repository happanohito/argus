<?php

use App\Http\Controllers\MonitoringController;
use Illuminate\Support\Facades\Route;

Route::post('/servers/{server}/metrics', [MonitoringController::class, 'ingest'])->name('api.server-metrics.store');
