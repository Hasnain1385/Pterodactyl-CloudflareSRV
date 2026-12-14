<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Observers\AllocationObserver;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Observers\NodeObserver;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Observers\ServerObserver;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\BackendForwardingService;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\CloudflareApiClient;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\SrvSyncService;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\UpdateService;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\VelocitySyncService;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\VelocityTomlService;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Throwable;

class CloudflareSrvServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CloudflareApiClient::class);
        $this->app->singleton(BackendForwardingService::class);
        $this->app->singleton(VelocityTomlService::class);
        $this->app->singleton(VelocitySyncService::class);
        $this->app->singleton(SrvSyncService::class);
        $this->app->singleton(UpdateService::class);
    }

    public function boot(): void
    {
        try {
            if (!Schema::hasTable('cloudflaresrv_settings')) {
                return;
            }
        } catch (Throwable) {
            return;
        }

        Server::observe(ServerObserver::class);
        Allocation::observe(AllocationObserver::class);
        Node::observe(NodeObserver::class);
    }
}
