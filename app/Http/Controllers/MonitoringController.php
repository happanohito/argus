<?php

namespace App\Http\Controllers;

use App\Actions\StoreServerMetrics;
use App\Http\Requests\IngestServerMetricsRequest;
use App\Models\Server;
use App\Models\ServerMetric;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MonitoringController extends Controller
{
    public function show(Request $request, Server $server): Response
    {
        $canAdminister = $request->user()->can('administer');

        return response()->view('app', [
            'page' => 'monitoring',
            'props' => [
                'csrfToken' => csrf_token(),
                'canAdminister' => $canAdminister,
                'server' => $server->only($canAdminister ? ['id', 'name', 'host'] : ['id', 'name']),
                ...$this->snapshotData($server),
                'snapshotPath' => route('servers.monitoring.snapshot', $server, absolute: false),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function snapshot(Server $server): JsonResponse
    {
        return response()->json($this->snapshotData($server))->header('Cache-Control', 'no-store');
    }

    public function ingest(IngestServerMetricsRequest $request, Server $server): Response
    {
        abort_unless(StoreServerMetrics::store($server, $request->tokenHash(), $request->validated()), 401);

        return response()->noContent();
    }

    private function snapshotData(Server $server): array
    {
        $receivedAt = $server->metrics_received_at;
        $now = now()->toImmutable();
        $history = $server->metrics()
            ->whereBetween('received_at', [$now->subHour(), $now])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get(['cpu_percent', 'memory_percent', 'received_at'])
            ->map(fn (ServerMetric $metric): array => [
                'timestamp' => $metric->received_at->timestamp,
                'cpuPercent' => $metric->cpu_percent,
                'memoryPercent' => $metric->memory_percent,
            ])->all();

        return [
            'cpuPercent' => $server->cpu_percent,
            'memoryPercent' => $server->memory_percent,
            'receivedAt' => $receivedAt?->toIso8601String(),
            'receiving' => $receivedAt !== null && $receivedAt->isAfter($now->subMinutes(2)),
            'history' => $history,
            'historyEnd' => $now->timestamp,
        ];
    }
}
