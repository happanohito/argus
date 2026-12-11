<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'host', 'notes'])]
#[Hidden(['monitoring_token_hash'])]
class Server extends Model
{
    public function monitoringAlerts(): HasMany
    {
        return $this->hasMany(MonitoringAlert::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(ServerMetric::class);
    }

    protected function casts(): array
    {
        return [
            'cpu_percent' => 'float',
            'memory_percent' => 'float',
            'metrics_received_at' => 'immutable_datetime',
        ];
    }
}
