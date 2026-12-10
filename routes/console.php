<?php

use App\Models\ServerMetric;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [ServerMetric::class]])
    ->everyMinute()
    ->withoutOverlapping(10);
