<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'host', 'provider'])]
#[Hidden(['monitoring_token_hash'])]
class Server extends Model
{
    protected function casts(): array
    {
        return [
            'cpu_percent' => 'float',
            'memory_percent' => 'float',
            'metrics_received_at' => 'immutable_datetime',
        ];
    }
}
