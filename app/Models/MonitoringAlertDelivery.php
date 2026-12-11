<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'sent_at', 'skipped_at'])]
class MonitoringAlertDelivery extends Model
{
    public $timestamps = false;

    public function alert(): BelongsTo
    {
        return $this->belongsTo(MonitoringAlert::class, 'monitoring_alert_id');
    }

    protected function casts(): array
    {
        return [
            'sent_at' => 'immutable_datetime',
            'skipped_at' => 'immutable_datetime',
        ];
    }
}
