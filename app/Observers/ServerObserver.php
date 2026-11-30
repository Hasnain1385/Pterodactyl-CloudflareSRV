<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Observers;

use Illuminate\Support\Facades\Log;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\SrvSyncService;
use Pterodactyl\Models\Server;
use Throwable;

class ServerObserver
{
    public function __construct(
        private SrvSyncService $syncService,
    ) {
    }

    public function created(Server $server): void
    {
        $this->safeSync($server);
    }

    public function updated(Server $server): void
    {
        $relevant = [
            'allocation_id',
            'node_id',
            'egg_id',
            'status',
            'installed_at',
            'name',
        ];

        if (!$server->wasChanged($relevant)) {
            return;
        }

        $this->safeSync($server);
    }

    public function deleting(Server $server): void
    {
        try {
            $this->syncService->deleteForServerId((int) $server->id);
        } catch (Throwable $e) {
            // Leave the record row in cloudflaresrv_records so the scheduled sync job retries deletion.
            Log::warning('[CloudflareSRV] Failed to delete SRV record during server deletion; scheduled sync will retry.', [
                'server_id' => $server->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function safeSync(Server $server): void
    {
        try {
            $this->syncService->syncServer($server);
        } catch (Throwable $e) {
            Log::warning('[CloudflareSRV] Observer sync failed for server.', [
                'server_id' => $server->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
