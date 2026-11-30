<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Observers;

use Illuminate\Support\Facades\Log;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\SrvSyncService;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Throwable;

class NodeObserver
{
    public function __construct(
        private SrvSyncService $syncService,
    ) {
    }

    public function updated(Node $node): void
    {
        if (!$node->wasChanged(['fqdn'])) {
            return;
        }

        Server::query()
            ->where('node_id', $node->id)
            ->chunkById(50, function ($servers) {
                foreach ($servers as $server) {
                    try {
                        $this->syncService->syncServer($server);
                    } catch (Throwable $e) {
                        Log::warning('[CloudflareSRV] Node observer sync failed.', [
                            'server_id' => $server->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }
}
