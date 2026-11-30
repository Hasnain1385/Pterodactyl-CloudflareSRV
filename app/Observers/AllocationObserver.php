<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Observers;

use Illuminate\Support\Facades\Log;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\SrvSyncService;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Throwable;

class AllocationObserver
{
    public function __construct(
        private SrvSyncService $syncService,
    ) {
    }

    public function updated(Allocation $allocation): void
    {
        if (!$allocation->server_id || !$allocation->wasChanged(['ip_alias', 'port', 'ip'])) {
            return;
        }

        $server = Server::query()->find($allocation->server_id);
        if (!$server || (int) $server->allocation_id !== (int) $allocation->id) {
            return;
        }

        try {
            $this->syncService->syncServer($server);
        } catch (Throwable $e) {
            Log::warning('[CloudflareSRV] Allocation observer sync failed.', [
                'server_id' => $server->id,
                'allocation_id' => $allocation->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
