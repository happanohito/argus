<?php

namespace App\Actions;

use App\Models\Server;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

class StoreServerMetrics
{
    public static function store(Server $server, #[SensitiveParameter] string $tokenHash, array $metrics): bool
    {
        return DB::transaction(function () use ($server, $tokenHash, $metrics): bool {
            // A token may be rotated after initial authentication and before this write.
            $authenticatedServer = Server::query()->whereKey($server->getKey())
                ->where('monitoring_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($authenticatedServer === null) {
                return false;
            }

            $receivedAt = now();
            $authenticatedServer->forceFill([...$metrics, 'metrics_received_at' => $receivedAt])->save();
            $authenticatedServer->metrics()->create([...$metrics, 'received_at' => $receivedAt]);

            return true;
        });
    }
}
