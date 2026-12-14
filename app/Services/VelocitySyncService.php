<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvEggConfig;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvNodeConfig;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvRecord;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvSetting;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvVelocityEntry;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvVelocityProxy;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Repositories\Wings\DaemonCommandRepository;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use RuntimeException;
use Throwable;

class VelocitySyncService
{
    public function __construct(
        private VelocityTomlService $toml,
        private BackendForwardingService $backendForwarding,
    ) {
    }

    /**
     * Reconcile all enabled Velocity proxies in a single batched pass per proxy.
     *
     * @return array{proxies: int, synced: int, unchanged: int, reloaded: int, servers_registered: int, errors: string[]}
     */
    public function syncAllProxies(bool $forceBackendCheck = false): array
    {
        $summary = [
            'proxies' => 0,
            'synced' => 0,
            'unchanged' => 0,
            'reloaded' => 0,
            'servers_registered' => 0,
            'errors' => [],
        ];

        $proxies = CloudflareSrvVelocityProxy::query()
            ->with(['server.node', 'server.allocation'])
            ->where('enabled', true)
            ->get();

        foreach ($proxies as $proxy) {
            $summary['proxies']++;
            try {
                $res = $this->syncProxy($proxy, $forceBackendCheck);
                if ($res['changed']) {
                    $summary['synced']++;
                } else {
                    $summary['unchanged']++;
                }
                if ($res['reloaded']) {
                    $summary['reloaded']++;
                }
                $summary['servers_registered'] += $res['servers_registered'];
                foreach ($res['errors'] as $err) {
                    $summary['errors'][] = "{$proxy->name}: {$err}";
                }
            } catch (Throwable $e) {
                $summary['errors'][] = "{$proxy->name}: {$e->getMessage()}";
            }
        }

        return $summary;
    }

    /**
     * Sync relevant Velocity proxies after a single server's SRV record, allocation, or state changes.
     */
    public function syncForServer(Server $server): void
    {
        $proxies = CloudflareSrvVelocityProxy::query()
            ->with(['server.node', 'server.allocation'])
            ->where('enabled', true)
            ->get();

        if ($proxies->isEmpty()) {
            return;
        }

        $trackedProxyIds = CloudflareSrvVelocityEntry::query()
            ->where('server_id', $server->id)
            ->pluck('proxy_id')
            ->all();

        foreach ($proxies as $proxy) {
            if (!$proxy->allowsNodeId($server->node_id) && !in_array($proxy->id, $trackedProxyIds, true)) {
                continue;
            }

            try {
                $this->syncProxy($proxy);
            } catch (Throwable $e) {
                Log::warning('[CloudflareSRV] Velocity proxy sync failed after server change.', [
                    'proxy_id' => $proxy->id,
                    'server_id' => $server->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Remove a deleted/ineligible server from all Velocity proxies that currently track it.
     */
    public function removeForServerId(int $serverId): void
    {
        $trackedProxyIds = CloudflareSrvVelocityEntry::query()
            ->where('server_id', $serverId)
            ->pluck('proxy_id')
            ->unique()
            ->all();

        if (empty($trackedProxyIds)) {
            return;
        }

        $proxies = CloudflareSrvVelocityProxy::query()
            ->with(['server.node', 'server.allocation'])
            ->whereIn('id', $trackedProxyIds)
            ->where('enabled', true)
            ->get();

        foreach ($proxies as $proxy) {
            try {
                $this->syncProxy($proxy);
            } catch (Throwable $e) {
                Log::warning('[CloudflareSRV] Velocity proxy cleanup failed during server deletion.', [
                    'proxy_id' => $proxy->id,
                    'server_id' => $serverId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Sync all eligible backend servers to a single Velocity proxy's velocity.toml via Wings.
     *
     * @return array{changed: bool, reloaded: bool, reload_note: string, servers_registered: int, errors: string[]}
     */
    public function syncProxy(CloudflareSrvVelocityProxy $proxy, bool $forceBackendCheck = false): array
    {
        if (!$proxy->enabled) {
            return $this->purgeProxy($proxy);
        }

        return $this->withProxyLock($proxy->id, function () use ($proxy, $forceBackendCheck): array {
            $proxy->loadMissing(['server.node', 'server.allocation']);
            $proxyServer = $proxy->server;

            if (!$proxyServer) {
                $msg = 'Linked Velocity server no longer exists in the panel.';
                $proxy->update(['last_error' => $msg]);
                throw new RuntimeException($msg);
            }

            if (in_array($proxyServer->status, [Server::STATUS_INSTALLING, Server::STATUS_INSTALL_FAILED], true)) {
                $msg = 'Velocity server is still installing or failed installation.';
                $proxy->update(['last_error' => $msg]);
                throw new RuntimeException($msg);
            }

            $setting = CloudflareSrvSetting::current();
            $allProxyServerIds = CloudflareSrvVelocityProxy::query()->pluck('server_id')->map('intval')->all();
            $nodeConfigs = CloudflareSrvNodeConfig::query()->get()->keyBy('node_id');
            $eggConfigs = CloudflareSrvEggConfig::query()->get()->keyBy('egg_id');

            $desiredServers = [];
            $desiredForcedHosts = [];
            $activeServerRecords = [];
            $entryErrors = [];
            $usedKeysLower = ['try' => true];

            $records = CloudflareSrvRecord::query()
                ->with(['server.allocation', 'server.node', 'server.egg.nest'])
                ->orderBy('server_id')
                ->get();

            foreach ($records as $record) {
                $server = $record->server;
                if (!$server) {
                    continue;
                }

                // Never add a Velocity proxy server as a backend inside itself or another proxy.
                if (in_array((int) $server->id, $allProxyServerIds, true)) {
                    continue;
                }

                if (!$proxy->allowsNodeId($server->node_id)) {
                    continue;
                }

                $eggConfig = $eggConfigs->get($server->egg_id);
                if (!$this->isServerEligibleForVelocity($server, $setting, $allProxyServerIds, $eggConfig)) {
                    continue;
                }

                $joinHost = strtolower(trim((string) $record->join_address));
                if ($joinHost === '') {
                    continue;
                }

                try {
                    $backendAddress = $this->resolveBackendAddress($server, $nodeConfigs->get($server->node_id));
                } catch (Throwable $e) {
                    $entryErrors[] = "Server #{$server->id} ({$server->name}): {$e->getMessage()}";
                    CloudflareSrvVelocityEntry::query()->updateOrCreate(
                        ['proxy_id' => $proxy->id, 'server_id' => $server->id],
                        [
                            'velocity_key' => $this->sanitizeKeyBase((string) $record->subdomain, (int) $server->id),
                            'forced_host' => $joinHost,
                            'backend_address' => '',
                            'last_error' => $e->getMessage(),
                        ]
                    );
                    continue;
                }

                $velocityKey = $this->allocateUniqueKey((string) $record->subdomain, (int) $server->id, $usedKeysLower);
                $desiredServers[$velocityKey] = $backendAddress;
                $desiredForcedHosts[$joinHost] = [$velocityKey];
                $activeServerRecords[(int) $server->id] = [
                    'server' => $server,
                    'velocity_key' => $velocityKey,
                    'forced_host' => $joinHost,
                    'backend_address' => $backendAddress,
                ];
            }

            $existingEntries = CloudflareSrvVelocityEntry::query()
                ->where('proxy_id', $proxy->id)
                ->get();

            $staleKeys = $existingEntries->pluck('velocity_key')->filter()->all();
            $staleHosts = $existingEntries->pluck('forced_host')->filter()->all();

            $configPath = ltrim(trim((string) ($proxy->config_path ?: 'velocity.toml')), '/');
            if ($configPath === '') {
                $configPath = 'velocity.toml';
            }

            try {
                /** @var DaemonFileRepository $fileRepo */
                $fileRepo = app(DaemonFileRepository::class);
                $currentToml = $fileRepo->setServer($proxyServer)->getContent($configPath);
            } catch (Throwable $e) {
                $msg = "Failed to read '{$configPath}' via Wings: {$e->getMessage()}";
                $proxy->update(['last_error' => $msg]);
                throw new RuntimeException($msg, 0, $e);
            }

            $forwardingMode = strtolower(trim((string) ($proxy->forwarding_mode ?: CloudflareSrvVelocityProxy::FORWARDING_MODERN)));
            if (!in_array($forwardingMode, [
                CloudflareSrvVelocityProxy::FORWARDING_NONE,
                CloudflareSrvVelocityProxy::FORWARDING_LEGACY,
                CloudflareSrvVelocityProxy::FORWARDING_BUNGEEGUARD,
                CloudflareSrvVelocityProxy::FORWARDING_MODERN,
            ], true)) {
                $forwardingMode = CloudflareSrvVelocityProxy::FORWARDING_MODERN;
            }

            $velocityOnlineMode = $this->toml->readTopLevelBoolean($currentToml, 'online-mode', false);
            $forwardingSecret = null;
            $secretCreated = false;

            if ($forwardingMode === CloudflareSrvVelocityProxy::FORWARDING_MODERN) {
                [$forwardingSecret, $secretCreated] = $this->ensureProxyForwardingSecret($proxy, $proxyServer, $currentToml);
            }

            $patched = $this->toml->patchConfig(
                $currentToml,
                $desiredServers,
                $desiredForcedHosts,
                $staleKeys,
                $staleHosts,
                cleanPlaceholders: (bool) $proxy->clean_placeholders,
                enablePingPassthrough: (bool) $proxy->enable_ping_passthrough,
                forwardingMode: $forwardingMode
            );

            $reloaded = false;
            $reloadNote = '';

            if ($patched['changed']) {
                try {
                    /** @var DaemonFileRepository $fileRepo */
                    $fileRepo = app(DaemonFileRepository::class);
                    $fileRepo->setServer($proxyServer)->putContent($configPath, $patched['content']);
                } catch (Throwable $e) {
                    $msg = "Failed to write '{$configPath}' via Wings: {$e->getMessage()}";
                    $proxy->update(['last_error' => $msg]);
                    throw new RuntimeException($msg, 0, $e);
                }
            }

            if (($patched['changed'] || $secretCreated) && $proxy->auto_reload && trim((string) $proxy->reload_command) !== '') {
                [$reloaded, $reloadNote] = $this->tryReloadProxyServer($proxyServer, (string) $proxy->reload_command);
            }

            $now = now();
            $activeServerIds = array_keys($activeServerRecords);
            $existingByServer = $existingEntries->keyBy('server_id');
            $desiredForwardingHash = $forwardingMode === CloudflareSrvVelocityProxy::FORWARDING_NONE
                ? 'none'
                : hash('sha256', $forwardingMode . '|' . ($velocityOnlineMode ? '1' : '0') . '|' . ($forwardingSecret ?? ''));

            foreach ($activeServerRecords as $serverId => $meta) {
                /** @var ?CloudflareSrvVelocityEntry $prevEntry */
                $prevEntry = $existingByServer->get($serverId);
                $forwardingHash = $prevEntry?->forwarding_hash;
                $forwardingStatus = $prevEntry?->forwarding_status;

                if ($forwardingMode === CloudflareSrvVelocityProxy::FORWARDING_NONE) {
                    $forwardingHash = 'none';
                    $forwardingStatus = 'Disabled';
                } elseif (!$proxy->auto_configure_backends) {
                    $forwardingStatus = 'Manual (' . $forwardingMode . ')';
                } elseif ($forceBackendCheck || !$prevEntry || $prevEntry->forwarding_hash !== $desiredForwardingHash) {
                    try {
                        $fwdRes = $this->backendForwarding->configureServer(
                            $meta['server'],
                            $forwardingMode,
                            $velocityOnlineMode,
                            $forwardingSecret
                        );
                        $forwardingHash = $fwdRes['configured'] ? $desiredForwardingHash : null;
                        $forwardingStatus = $fwdRes['status'];
                    } catch (Throwable $e) {
                        $forwardingHash = null;
                        $forwardingStatus = 'Backend config error: ' . $e->getMessage();
                        $entryErrors[] = "Server #{$serverId} forwarding: {$e->getMessage()}";
                    }
                }

                CloudflareSrvVelocityEntry::query()->updateOrCreate(
                    ['proxy_id' => $proxy->id, 'server_id' => $serverId],
                    [
                        'velocity_key' => $meta['velocity_key'],
                        'forced_host' => $meta['forced_host'],
                        'backend_address' => $meta['backend_address'],
                        'forwarding_hash' => $forwardingHash,
                        'forwarding_status' => $forwardingStatus ? substr($forwardingStatus, 0, 160) : null,
                        'last_synced_at' => $now,
                        'last_error' => null,
                    ]
                );
            }

            // Delete entries for servers no longer eligible/existing (except errored ones we just recorded above).
            $erroredServerIds = [];
            foreach ($records as $record) {
                if ($record->server && !isset($activeServerRecords[(int) $record->server->id])) {
                    $existingEntry = $existingEntries->firstWhere('server_id', $record->server->id);
                    if ($existingEntry && !empty($existingEntry->last_error) && $existingEntry->backend_address === '') {
                        $erroredServerIds[] = (int) $record->server->id;
                    }
                }
            }

            $keepIds = array_unique(array_merge($activeServerIds, $erroredServerIds));
            $deleteQuery = CloudflareSrvVelocityEntry::query()->where('proxy_id', $proxy->id);
            if (!empty($keepIds)) {
                $deleteQuery->whereNotIn('server_id', $keepIds);
            }
            $deleteQuery->delete();

            $proxy->update([
                'last_synced_at' => $now,
                'last_error' => !empty($entryErrors) ? implode(' | ', array_slice($entryErrors, 0, 3)) : null,
            ]);

            return [
                'changed' => $patched['changed'],
                'reloaded' => $reloaded,
                'reload_note' => $reloadNote,
                'servers_registered' => count($activeServerRecords),
                'errors' => $entryErrors,
            ];
        });
    }

    /**
     * Remove all plugin-managed entries from a Velocity proxy's velocity.toml and reload if running.
     *
     * @return array{changed: bool, reloaded: bool, reload_note: string, servers_registered: int, errors: string[]}
     */
    public function purgeProxy(CloudflareSrvVelocityProxy $proxy): array
    {
        return $this->withProxyLock($proxy->id, function () use ($proxy): array {
            $proxy->loadMissing('server');
            $proxyServer = $proxy->server;

            $existingEntries = CloudflareSrvVelocityEntry::query()
                ->where('proxy_id', $proxy->id)
                ->get();

            $staleKeys = $existingEntries->pluck('velocity_key')->filter()->all();
            $staleHosts = $existingEntries->pluck('forced_host')->filter()->all();

            $changed = false;
            $reloaded = false;
            $reloadNote = '';

            if ($proxyServer) {
                $configPath = ltrim(trim((string) ($proxy->config_path ?: 'velocity.toml')), '/');
                if ($configPath === '') {
                    $configPath = 'velocity.toml';
                }

                /** @var DaemonFileRepository $fileRepo */
                $fileRepo = app(DaemonFileRepository::class);
                $currentToml = $fileRepo->setServer($proxyServer)->getContent($configPath);

                $patched = $this->toml->patchConfig(
                    $currentToml,
                    [],
                    [],
                    $staleKeys,
                    $staleHosts
                );

                $changed = $patched['changed'];
                if ($changed) {
                    $fileRepo->setServer($proxyServer)->putContent($configPath, $patched['content']);
                    if ($proxy->auto_reload && trim((string) $proxy->reload_command) !== '') {
                        [$reloaded, $reloadNote] = $this->tryReloadProxyServer($proxyServer, (string) $proxy->reload_command);
                    }
                }
            }

            CloudflareSrvVelocityEntry::query()->where('proxy_id', $proxy->id)->delete();
            $proxy->update([
                'last_synced_at' => now(),
                'last_error' => null,
            ]);

            return [
                'changed' => $changed,
                'reloaded' => $reloaded,
                'reload_note' => $reloadNote,
                'servers_registered' => 0,
                'errors' => [],
            ];
        });
    }

    /**
     * Manually send the configured reload command to a Velocity proxy server.
     */
    public function reloadProxy(CloudflareSrvVelocityProxy $proxy): string
    {
        $proxy->loadMissing('server');
        if (!$proxy->server) {
            throw new RuntimeException('Linked Velocity server does not exist.');
        }

        $command = trim((string) ($proxy->reload_command ?: 'velocity reload'));
        if ($command === '') {
            $command = 'velocity reload';
        }

        if (!$this->isWingsServerRunning($proxy->server)) {
            throw new RuntimeException('Velocity server is currently offline; start it before reloading.');
        }

        /** @var DaemonCommandRepository $commandRepo */
        $commandRepo = app(DaemonCommandRepository::class);
        $commandRepo->setServer($proxy->server)->send($command);

        return "Sent '{$command}' to {$proxy->server->name}.";
    }

    /**
     * Resolve the backend private/local IP and port for a server from the panel allocation.
     */
    public function resolveBackendAddress(Server $server, ?CloudflareSrvNodeConfig $nodeConfig = null): string
    {
        $allocation = $server->allocation;
        $port = (int) ($allocation?->port ?? 0);
        if (!$allocation || $port <= 0) {
            throw new RuntimeException('Server has no primary allocation port.');
        }

        $nodeConfig ??= CloudflareSrvNodeConfig::query()->where('node_id', $server->node_id)->first();
        $localOverride = trim((string) ($nodeConfig?->local_ip_override ?? ''));
        $allocIp = trim((string) ($allocation->ip ?? ''));

        $ip = $localOverride !== '' ? $localOverride : $allocIp;

        if ($ip === '' || $ip === '0.0.0.0' || $ip === '::') {
            $nodeName = $server->node?->name ?? ('#' . $server->node_id);
            throw new RuntimeException(
                "Allocation IP is '{$ip}'; assign a private allocation IP or set Local/GRE IP Override for node '{$nodeName}'."
            );
        }

        if (str_contains($ip, ':') && !str_starts_with($ip, '[')) {
            return "[{$ip}]:{$port}";
        }

        return "{$ip}:{$port}";
    }

    /**
     * Determine whether an egg is suitable as a Velocity backend server by default.
     * Proxy eggs (Velocity, BungeeCord, Waterfall) and Bedrock eggs are excluded unless explicitly opted in.
     */
    public function isDefaultVelocityBackendEgg(?Egg $egg): bool
    {
        if (!$egg) {
            return false;
        }

        $haystack = strtolower(trim(
            ($egg->name ?? '') . ' ' .
            ($egg->nest?->name ?? '') . ' ' .
            implode(' ', is_array($egg->docker_images) ? $egg->docker_images : [])
        ));

        foreach (['bedrock', 'pocketmine', 'velocity', 'bungeecord', 'waterfall'] as $excluded) {
            if (str_contains($haystack, $excluded)) {
                return false;
            }
        }

        foreach (['minecraft', 'paper', 'purpur', 'spigot', 'forge', 'fabric', 'folia', 'mohist', 'arclight', 'neoforge', 'quilt'] as $keyword) {
            if (str_contains($haystack, $keyword)) {
                return true;
            }
        }

        return false;
    }

    public function isEggEnabledForVelocity(Server $server, ?CloudflareSrvEggConfig $eggConfig = null): bool
    {
        $eggConfig ??= CloudflareSrvEggConfig::query()->where('egg_id', $server->egg_id)->first();
        if ($eggConfig) {
            return (bool) $eggConfig->velocity_enabled;
        }

        $server->loadMissing('egg.nest');

        return $this->isDefaultVelocityBackendEgg($server->egg);
    }

    /**
     * @param  int[]  $allProxyServerIds
     */
    private function isServerEligibleForVelocity(
        Server $server,
        CloudflareSrvSetting $setting,
        array $allProxyServerIds,
        ?CloudflareSrvEggConfig $eggConfig
    ): bool {
        if (in_array((int) $server->id, $allProxyServerIds, true)) {
            return false;
        }

        if (!$server->allocation || !$server->node) {
            return false;
        }

        if (in_array($server->status, [Server::STATUS_INSTALLING, Server::STATUS_INSTALL_FAILED], true)) {
            return false;
        }

        if ($server->installed_at === null && $server->status !== null) {
            return false;
        }

        if ($setting->remove_on_suspend && $server->isSuspended()) {
            return false;
        }

        return $this->isEggEnabledForVelocity($server, $eggConfig);
    }

    /**
     * @param  array<string, true>  $usedKeysLower
     */
    private function allocateUniqueKey(string $subdomain, int $serverId, array &$usedKeysLower): string
    {
        $base = $this->sanitizeKeyBase($subdomain, $serverId);
        $candidate = $base;
        $attempt = 1;

        while (isset($usedKeysLower[strtolower($candidate)])) {
            $attempt++;
            $suffix = $attempt === 2 ? '-' . $serverId : '-' . $serverId . '-' . $attempt;
            $candidate = substr($base, 0, max(1, 64 - strlen($suffix))) . $suffix;
        }

        $usedKeysLower[strtolower($candidate)] = true;

        return $candidate;
    }

    private function sanitizeKeyBase(string $subdomain, int $serverId): string
    {
        $clean = strtolower(trim($subdomain));
        $clean = (string) preg_replace('/[^a-z0-9_-]+/', '-', $clean);
        $clean = trim($clean, '-_');

        if ($clean === '' || $clean === 'try') {
            $clean = 'srv-' . $serverId;
        }

        return substr($clean, 0, 64);
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function tryReloadProxyServer(Server $proxyServer, string $command): array
    {
        try {
            if (!$this->isWingsServerRunning($proxyServer)) {
                return [false, 'Proxy is offline; velocity.toml updated for next start.'];
            }

            /** @var DaemonCommandRepository $commandRepo */
            $commandRepo = app(DaemonCommandRepository::class);
            $commandRepo->setServer($proxyServer)->send($command);

            return [true, "Sent '{$command}' to proxy console."];
        } catch (Throwable $e) {
            Log::warning('[CloudflareSRV] velocity.toml updated, but reload command failed.', [
                'server_id' => $proxyServer->id,
                'command' => $command,
                'error' => $e->getMessage(),
            ]);

            return [false, 'Config saved, reload skipped: ' . $e->getMessage()];
        }
    }

    private function isWingsServerRunning(Server $server): bool
    {
        try {
            /** @var DaemonServerRepository $serverRepo */
            $serverRepo = app(DaemonServerRepository::class);
            $details = $serverRepo->setServer($server)->getDetails();
            $state = strtolower((string) ($details['state'] ?? $details['current_state'] ?? ''));

            return $state === 'running';
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    private function withProxyLock(int $proxyId, callable $callback): mixed
    {
        try {
            return Cache::lock("cfsrv:velocity:proxy:{$proxyId}", 15)->block(5, $callback);
        } catch (Throwable) {
            return $callback();
        }
    }

    /**
     * Read or generate Velocity's forwarding.secret file via Wings and cache it encrypted on the proxy model.
     *
     * @return array{0: string, 1: bool}
     */
    private function ensureProxyForwardingSecret(
        CloudflareSrvVelocityProxy $proxy,
        Server $proxyServer,
        string $tomlContent
    ): array {
        $secretFile = ltrim($this->toml->readTopLevelString($tomlContent, 'forwarding-secret-file', 'forwarding.secret'), '/');
        if ($secretFile === '' || str_contains($secretFile, '..')) {
            $secretFile = 'forwarding.secret';
        }

        /** @var DaemonFileRepository $fileRepo */
        $fileRepo = app(DaemonFileRepository::class);

        $secret = '';
        try {
            $secret = trim($fileRepo->setServer($proxyServer)->getContent($secretFile));
        } catch (Throwable) {
            $secret = '';
        }

        $created = false;
        if ($secret === '') {
            $secret = $proxy->getForwardingSecret() ?: Str::random(16);
            $fileRepo->setServer($proxyServer)->putContent($secretFile, $secret . "\n");
            $created = true;
        }

        if ($proxy->getForwardingSecret() !== $secret) {
            $proxy->setForwardingSecret($secret);
            $proxy->save();
        }

        return [$secret, $created];
    }
}
