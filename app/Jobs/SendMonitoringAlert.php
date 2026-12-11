<?php

namespace App\Jobs;

use App\Models\MonitoringAlertDelivery;
use App\Models\User;
use App\Notifications\MonitoringAlertNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

class SendMonitoringAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [60, 300, 900];

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        DB::transaction(function (): void {
            $delivery = MonitoringAlertDelivery::query()->lockForUpdate()->find($this->deliveryId);
            if ($delivery === null || $delivery->sent_at !== null || $delivery->skipped_at !== null) {
                return;
            }

            $recipient = User::query()->where('is_admin', true)->find($delivery->user_id);
            if ($recipient === null) {
                $delivery->update(['skipped_at' => now()]);

                return;
            }

            if (config('mail.default') !== 'smtp') {
                throw new RuntimeException('Configure MAIL_MAILER=smtp before delivering monitoring alerts.');
            }

            Notification::sendNow($recipient, new MonitoringAlertNotification($delivery->alert));
            $delivery->update(['sent_at' => now()]);
        });
    }
}
