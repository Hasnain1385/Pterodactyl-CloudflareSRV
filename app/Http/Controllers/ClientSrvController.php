<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvRecord;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvSetting;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\SrvSyncService;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\Server;
use RuntimeException;
use Throwable;

class ClientSrvController extends Controller
{
    public function __construct(
        private SrvSyncService $syncService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        $setting = CloudflareSrvSetting::current();
        if (!$setting->isConfigured()) {
            return response()->json([
                'configured' => false,
                'servers' => (object) [],
            ]);
        }

        $recordsQuery = CloudflareSrvRecord::query()
            ->with(['server.allocation', 'server.node'])
            ->whereHas('server', function ($q) use ($user) {
                if (!$user->root_admin) {
                    $q->where(function ($sq) use ($user) {
                        $sq->where('owner_id', $user->id)
                            ->orWhereHas('subusers', fn ($sub) => $sub->where('user_id', $user->id));
                    });
                }
            });

        $map = [];
        foreach ($recordsQuery->get() as $record) {
            $server = $record->server;
            if (!$server) {
                continue;
            }

            $entry = [
                'join_address' => $record->join_address,
                'raw_addresses' => $this->collectRawAddresses($server),
            ];

            if (!empty($server->uuidShort)) {
                $map[$server->uuidShort] = $entry;
            }
            if (!empty($server->uuid)) {
                $map[$server->uuid] = $entry;
            }
        }

        return response()->json([
            'configured' => true,
            'servers' => empty($map) ? (object) [] : $map,
        ]);
    }

    public function show(Request $request, string $server): JsonResponse
    {
        [$serverModel, $canEdit] = $this->resolveAuthorizedServer($request, $server, false);
        $setting = CloudflareSrvSetting::current();

        $configured = $setting->isConfigured();
        $serviceProto = $configured ? $this->syncService->resolveServiceProtocol($serverModel, $setting) : null;
        $eligible = $configured && $serviceProto !== null && $this->syncService->isServerEligible($serverModel, $setting);

        $record = CloudflareSrvRecord::query()->where('server_id', $serverModel->id)->first();
        if ($eligible && !$record) {
            try {
                $this->syncService->syncServer($serverModel);
                $record = CloudflareSrvRecord::query()->where('server_id', $serverModel->id)->first();
            } catch (Throwable) {
                $record = CloudflareSrvRecord::query()->where('server_id', $serverModel->id)->first();
            }
        }

        return response()->json($this->serializePayload($serverModel, $setting, $record, $eligible, $canEdit));
    }

    public function update(Request $request, string $server): JsonResponse
    {
        [$serverModel, $canEdit] = $this->resolveAuthorizedServer($request, $server, true);

        $validated = $request->validate([
            'subdomain' => ['required', 'string', 'min:1', 'max:63'],
        ]);

        try {
            $record = $this->syncService->updateCustomSubdomain($serverModel, (string) $validated['subdomain']);
        } catch (RuntimeException $e) {
            return response()->json([
                'errors' => [[
                    'code' => 'ValidationException',
                    'status' => '422',
                    'detail' => $e->getMessage(),
                ]],
            ], 422);
        }

        $setting = CloudflareSrvSetting::current();

        return response()->json($this->serializePayload($serverModel, $setting, $record, true, $canEdit));
    }

    public function reset(Request $request, string $server): JsonResponse
    {
        [$serverModel, $canEdit] = $this->resolveAuthorizedServer($request, $server, true);

        try {
            $record = $this->syncService->resetToAutoSubdomain($serverModel);
        } catch (RuntimeException $e) {
            return response()->json([
                'errors' => [[
                    'code' => 'SyncException',
                    'status' => '422',
                    'detail' => $e->getMessage(),
                ]],
            ], 422);
        }

        $setting = CloudflareSrvSetting::current();

        return response()->json($this->serializePayload($serverModel, $setting, $record, true, $canEdit));
    }

    /**
     * @return array{0: Server, 1: bool}
     */
    private function resolveAuthorizedServer(Request $request, string $identifier, bool $requireEditPermission): array
    {
        $user = $request->user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        $server = Server::query()
            ->with(['allocation', 'node', 'egg.nest'])
            ->where('uuidShort', $identifier)
            ->orWhere('uuid', $identifier)
            ->first();

        if (!$server) {
            abort(404, 'Server not found.');
        }

        $isOwnerOrAdmin = (bool) $user->root_admin || (int) $server->owner_id === (int) $user->id;
        $canEdit = $isOwnerOrAdmin;

        if (!$isOwnerOrAdmin) {
            $subuser = $server->subusers()->where('user_id', $user->id)->first();
            if (!$subuser) {
                abort(403, 'You do not have permission to access this server.');
            }

            $permissions = is_array($subuser->permissions) ? $subuser->permissions : [];
            $canEdit = in_array(Permission::ACTION_ALLOCATION_UPDATE, $permissions, true);

            if ($requireEditPermission && !$canEdit) {
                abort(403, 'You do not have permission to modify network addresses for this server.');
            }
        }

        return [$server, $canEdit];
    }

    private function serializePayload(
        Server $server,
        CloudflareSrvSetting $setting,
        ?CloudflareSrvRecord $record,
        bool $eligible,
        bool $canEdit
    ): array {
        $allocation = $server->allocation;
        $fallbackHost = $allocation?->ip_alias ?: ($allocation?->ip ?: ($server->node?->fqdn ?: ''));
        $fallbackPort = (int) ($allocation?->port ?? 0);
        $fallbackAddress = ($fallbackHost !== '' && $fallbackPort > 0) ? "{$fallbackHost}:{$fallbackPort}" : '';

        return [
            'configured' => $setting->isConfigured(),
            'eligible' => $eligible,
            'can_edit' => $canEdit,
            'join_address' => $record?->join_address,
            'subdomain' => $record?->subdomain,
            'domain' => $record?->domain ?? $setting->base_domain,
            'service' => $record?->service ?? $setting->default_service,
            'protocol' => $record?->protocol ?? $setting->default_protocol,
            'srv_fqdn' => $record?->fqdn,
            'target' => $record?->target,
            'port' => $record?->port ?? ($fallbackPort > 0 ? $fallbackPort : null),
            'fallback_address' => $fallbackAddress,
            'raw_addresses' => $this->collectRawAddresses($server),
            'is_custom' => (bool) ($record?->is_custom ?? false),
            'synced' => (bool) ($record && !empty($record->cf_record_id) && empty($record->last_error)),
            'last_error' => $record?->last_error,
            'last_synced_at' => $record?->last_synced_at?->toIso8601String(),
            'min_length' => (int) $setting->min_subdomain_length,
            'max_length' => (int) $setting->max_subdomain_length,
        ];
    }

    /**
     * Collect all host:port representations Pterodactyl's frontend might render for the primary allocation.
     *
     * @return string[]
     */
    private function collectRawAddresses(Server $server): array
    {
        $allocation = $server->allocation;
        $port = (int) ($allocation?->port ?? 0);
        if (!$allocation || $port <= 0) {
            return [];
        }

        $hosts = array_filter([
            $allocation->ip_alias,
            $allocation->ip,
            $server->node?->fqdn,
        ], static fn (?string $value): bool => is_string($value) && trim($value) !== '');

        $addresses = [];
        foreach (array_unique($hosts) as $host) {
            $addresses[] = trim($host) . ':' . $port;
        }

        return $addresses;
    }
}
