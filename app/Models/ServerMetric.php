<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['cpu_percent', 'memory_percent', 'received_at'])]
class ServerMetric extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'cpu_percent' => 'float',
            'memory_percent' => 'float',
            'received_at' => 'immutable_datetime',
        ];
    }

    public function prunable(): Builder
    {
        return static::where('received_at', '<=', now()->subHours(24));
    }
}
