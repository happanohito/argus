<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Models\ServerMetric;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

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

    public function ingest(Request $request, Server $server): Response
    {
        abort_unless($request->isSecure(), 403);

        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1, 401);

        $hash = hash('sha256', $token);
        abort_unless($server->monitoring_token_hash && hash_equals($server->monitoring_token_hash, $hash), 401);

        $percentage = static function (string $attribute, mixed $value, Closure $fail): void {
            if ((! is_int($value) && ! is_float($value)) || ! ($value >= 0 && $value <= 100)) {
                $fail('The '.$attribute.' must be a number between 0 and 100.');
            }
        };
        $metrics = $request->validate([
            'cpu_percent' => ['required', $percentage],
            'memory_percent' => ['required', $percentage],
        ]);

        DB::transaction(function () use ($server, $hash, $metrics): void {
            $authenticatedServer = Server::query()->whereKey($server->getKey())
                ->where('monitoring_token_hash', $hash)
                ->lockForUpdate()
                ->first();

            abort_unless($authenticatedServer, 401);

            $receivedAt = now();
            $authenticatedServer->forceFill([...$metrics, 'metrics_received_at' => $receivedAt])->save();
            $authenticatedServer->metrics()->create([...$metrics, 'received_at' => $receivedAt]);
        });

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
