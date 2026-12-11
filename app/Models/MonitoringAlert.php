<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['kind', 'detected_at', 'last_received_at', 'measured_percent', 'resolved_at'])]
class MonitoringAlert extends Model
{
    public $timestamps = false;

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(MonitoringAlertDelivery::class);
    }

    protected function casts(): array
    {
        return [
            'kind' => MonitoringAlertKind::class,
            'detected_at' => 'immutable_datetime',
            'last_received_at' => 'immutable_datetime',
            'measured_percent' => 'float',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
