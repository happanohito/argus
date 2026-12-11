<?php

use App\Models\ServerMetric;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [ServerMetric::class]])
    ->everyMinute()
    ->withoutOverlapping(10);

Schedule::command('argus:monitoring:check-alerts')
    ->everyMinute()
    ->withoutOverlapping(10);
