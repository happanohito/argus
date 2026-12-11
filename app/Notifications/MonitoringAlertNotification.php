<?php

namespace App\Notifications;

use App\Models\MonitoringAlert;
use App\Models\MonitoringAlertKind;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MonitoringAlertNotification extends Notification
{
    public function __construct(private MonitoringAlert $alert) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $alert = $this->alert;
        $server = $alert->server;
        $description = match ($alert->kind) {
            MonitoringAlertKind::ReceptionLost => '検知時点で、監視データが5分以上届いていませんでした。',
            MonitoringAlertKind::CpuHigh => sprintf('CPU使用率が5分間95%%以上でした。検知時の測定値は%.1f%%です。', $alert->measured_percent),
            MonitoringAlertKind::MemoryHigh => sprintf('メモリ使用率が5分間90%%以上でした。検知時の測定値は%.1f%%です。', $alert->measured_percent),
        };

        return (new MailMessage)
            ->mailer('smtp')
            ->subject('【argus】'.$alert->kind->label())
            ->greeting($alert->kind->label().'を検知しました')
            ->line('対象サーバー '.$server->name)
            ->line($description)
            ->line('検知日時 '.$alert->detected_at->toIso8601String())
            ->line('最終受信 '.$alert->last_received_at->toIso8601String())
            ->action('監視画面を開く', route('servers.monitoring.show', $server));
    }
}
