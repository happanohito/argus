<?php

namespace App\Console\Commands;

use App\Jobs\SendMonitoringAlert;
use App\Models\MonitoringAlert;
use App\Models\MonitoringAlertKind;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class CheckMonitoringAlerts extends Command
{
    protected $signature = 'argus:monitoring:check-alerts';

    protected $description = 'Detect monitoring incidents and queue one notification per administrator';

    private const SUSTAINED_SECONDS = 300;

    private const MAX_SAMPLE_GAP_SECONDS = 45;

    public function handle(): int
    {
        if (config('mail.default') !== 'smtp') {
            return self::SUCCESS;
        }

        $administratorIds = User::query()->where('is_admin', true)->pluck('id');
        if ($administratorIds->isEmpty()) {
            return self::SUCCESS;
        }

        $checkedAt = now()->toImmutable();
        $relations = [
            // Include a sample before the five-minute boundary even when the latest sample is 45 seconds old.
            'metrics' => fn ($metrics) => $metrics->whereBetween('received_at', [
                $checkedAt->subSeconds(self::SUSTAINED_SECONDS + 2 * self::MAX_SAMPLE_GAP_SECONDS),
                $checkedAt,
            ])->orderByDesc('received_at')->orderByDesc('id')
                ->select(['server_id', 'cpu_percent', 'memory_percent', 'received_at']),
            'monitoringAlerts' => fn ($alerts) => $alerts->whereNull('resolved_at'),
        ];

        Server::query()
            ->whereNotNull('metrics_received_at')
            ->select(['id', 'metrics_received_at', 'cpu_percent', 'memory_percent'])
            ->with($relations)
            ->chunkById(100, function ($servers) use ($administratorIds, $checkedAt, $relations): void {
                foreach ($servers as $server) {
                    if ($this->transitions($server, $checkedAt) !== []) {
                        DB::transaction(
                            fn () => $this->saveTransitions($server->id, $checkedAt, $administratorIds, $relations),
                            attempts: 3,
                        );
                    }
                }
            });

        return self::SUCCESS;
    }

    /** @return array<string, array{MonitoringAlert|null, float|null}> */
    private function transitions(Server $server, CarbonImmutable $checkedAt): array
    {
        $receivedAt = $server->metrics_received_at;
        if ($receivedAt === null || $receivedAt->isAfter($checkedAt)) {
            return [];
        }

        $samples = collect();
        if ($receivedAt->timestamp >= $checkedAt->timestamp - self::MAX_SAMPLE_GAP_SECONDS) {
            $samples = $server->metrics->where('received_at', '<=', $receivedAt);
        }

        $conditions = [
            MonitoringAlertKind::ReceptionLost->value => [
                $receivedAt->timestamp <= $checkedAt->timestamp - self::SUSTAINED_SECONDS,
                $this->sustained($samples, fn (ServerMetric $sample): bool => true),
                null,
            ],
            MonitoringAlertKind::CpuHigh->value => [
                $this->sustained($samples, fn (ServerMetric $sample): bool => $sample->cpu_percent >= 95),
                $this->sustained($samples, fn (ServerMetric $sample): bool => $sample->cpu_percent < 90),
                $server->cpu_percent,
            ],
            MonitoringAlertKind::MemoryHigh->value => [
                $this->sustained($samples, fn (ServerMetric $sample): bool => $sample->memory_percent >= 90),
                $this->sustained($samples, fn (ServerMetric $sample): bool => $sample->memory_percent < 85),
                $server->memory_percent,
            ],
        ];

        $activeAlerts = $server->monitoringAlerts->keyBy(fn (MonitoringAlert $alert) => $alert->kind->value);
        $transitions = [];

        foreach ($conditions as $kind => [$triggered, $recovered, $measurement]) {
            $active = $activeAlerts->get($kind);
            if ($active === null ? $triggered : $recovered) {
                $transitions[$kind] = [$active, $measurement];
            }
        }

        return $transitions;
    }

    private function saveTransitions(int $serverId, CarbonImmutable $checkedAt, Collection $administratorIds, array $relations): void
    {
        // Recheck under the same server lock used by ingestion, since measurements may have changed.
        $server = Server::query()->with($relations)->lockForUpdate()->find($serverId);
        if ($server === null) {
            return;
        }

        foreach ($this->transitions($server, $checkedAt) as $kind => [$active, $measurement]) {
            if ($active !== null) {
                $active->update(['resolved_at' => $checkedAt]);

                continue;
            }

            $alert = $server->monitoringAlerts()->create([
                'kind' => $kind,
                'detected_at' => $checkedAt,
                'last_received_at' => $server->metrics_received_at,
                'measured_percent' => $measurement,
            ]);

            foreach ($administratorIds as $administratorId) {
                $delivery = $alert->deliveries()->create(['user_id' => $administratorId]);
                Queue::connection('monitoring')->push(new SendMonitoringAlert($delivery->id));
            }
        }
    }

    /** @param Collection<int, ServerMetric> $samples Newest first. */
    private function sustained(Collection $samples, Closure $matches): bool
    {
        $latest = $samples->first()?->received_at->timestamp;
        $previous = $latest;

        foreach ($samples as $sample) {
            $timestamp = $sample->received_at->timestamp;
            if ($previous - $timestamp > self::MAX_SAMPLE_GAP_SECONDS || ! $matches($sample)) {
                return false;
            }
            if ($latest - $timestamp >= self::SUSTAINED_SECONDS) {
                return true;
            }

            $previous = $timestamp;
        }

        return false;
    }
}
