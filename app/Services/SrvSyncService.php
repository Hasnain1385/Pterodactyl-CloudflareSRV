<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvEggConfig;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvNodeConfig;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvRecord;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvSetting;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvVelocityProxy;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use RuntimeException;
use Throwable;

class SrvSyncService
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $zoneSrvCache = [];

    /** @var array<int, string> */
    private array $nodePublicTargetCache = [];

    /** @var array<int, string> */
    private array $proxyPublicTargetCache = [];

    private bool $deferVelocitySync = false;

    public function __construct(
        private CloudflareApiClient $cloudflare,
    ) {
    }

    /**
     * Reconcile all deployed servers and remove orphaned records for deleted/terminated servers.
     *
     * @return array{created: int, updated: int, deleted: int, unchanged: int, skipped: int, errors: string[], velocity?: array<string, mixed>}
     */
    public function reconcileAll(bool $verifyWithCloudflare = false, bool $forceAdopt = false): array
    {
        $summary = [
            'created' => 0,
            'updated' => 0,
            'deleted' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        $setting = CloudflareSrvSetting::current();
        if (!$setting->isConfigured()) {
            return $summary;
        }

        $this->zoneSrvCache = [];
        $this->nodePublicTargetCache = [];
        $this->proxyPublicTargetCache = [];
        $this->deferVelocitySync = true;

        try {
            // 0. Clean up any legacy wildcard DNS records left over from v1.2.0.
            $legacyWildcards = CloudflareSrvVelocityProxy::query()
                ->whereNotNull('wildcard_dns_record_id')
                ->where('wildcard_dns_record_id', '!=', '')
                ->get();
            foreach ($legacyWildcards as $legacyProxy) {
                $isActiveProxyIpRecord = $legacyProxy->enabled
                    && $legacyProxy->route_dns_through_proxy
                    && !empty($legacyProxy->proxy_target)
                    && filter_var($legacyProxy->proxy_target, FILTER_VALIDATE_IP) !== false
                    && strcasecmp((string) $legacyProxy->wildcard_dns_target, (string) $legacyProxy->proxy_target) === 0;
                if (!$isActiveProxyIpRecord) {
                    $this->cleanupProxyWildcardDnsRecord($legacyProxy, $setting);
                }
            }
            // 1. Clean up records whose servers no longer exist.
            $orphans = CloudflareSrvRecord::query()
                ->whereNotIn('server_id', Server::query()->select('id'))
                ->get();

            foreach ($orphans as $orphan) {
                try {
                    $this->deleteRecordModel($orphan, $setting);
                    $summary['deleted']++;
                } catch (Throwable $e) {
                    $summary['errors'][] = "Orphan server #{$orphan->server_id}: {$e->getMessage()}";
                }
            }

            // 2. Sync all existing servers in chunks.
            Server::query()
                ->with(['allocation', 'node', 'egg.nest'])
                ->chunkById(50, function ($servers) use (&$summary, $verifyWithCloudflare, $forceAdopt) {
                    foreach ($servers as $server) {
                        try {
                            $result = $this->syncServer($server, $verifyWithCloudflare, $forceAdopt);
                            if (isset($summary[$result])) {
                                $summary[$result]++;
                            }
                        } catch (Throwable $e) {
                            $summary['errors'][] = "Server #{$server->id} ({$server->name}): {$e->getMessage()}";
                        }
                    }
                });
        } finally {
            $this->deferVelocitySync = false;
        }

        try {
            $velocitySummary = app(VelocitySyncService::class)->syncAllProxies();
            $summary['velocity'] = $velocitySummary;
            foreach ($velocitySummary['errors'] ?? [] as $vErr) {
                $summary['errors'][] = "[Velocity] {$vErr}";
            }
        } catch (Throwable $e) {
            $summary['errors'][] = "[Velocity] {$e->getMessage()}";
        }

        return $summary;
    }

    /**
     * Sync a single server's SRV record based on its current state, egg, allocation, and target.
     *
     * @return 'created'|'updated'|'deleted'|'unchanged'|'skipped'
     */
    public function syncServer(Server $server, bool $verifyWithCloudflare = false, bool $forceAdopt = false): string
    {
        $setting = CloudflareSrvSetting::current();
        if (!$setting->isConfigured()) {
            return 'skipped';
        }

        $server->loadMissing(['allocation', 'node', 'egg.nest']);
        $existing = CloudflareSrvRecord::query()->where('server_id', $server->id)->first();

        if (!$this->isServerEligible($server, $setting)) {
            if ($existing) {
                $this->deleteRecordModel($existing, $setting);
                $this->triggerVelocitySyncForServer($server);

                return 'deleted';
            }

            $this->triggerVelocitySyncForServer($server);

            return 'skipped';
        }

        $serviceProto = $this->resolveServiceProtocol($server, $setting);
        if ($serviceProto === null) {
            if ($existing) {
                $this->deleteRecordModel($existing, $setting);
                $this->triggerVelocitySyncForServer($server);

                return 'deleted';
            }

            $this->triggerVelocitySyncForServer($server);

            return 'skipped';
        }

        [$service, $protocol] = $serviceProto;
        $domain = $this->normalizeDomain((string) $setting->base_domain);
        [$target, $port] = $this->resolveTargetAndPort($server, $setting);

        if ($target === null || $port <= 0) {
            $message = $target === null
                ? 'No valid hostname target could be resolved (set proxy target, node Public IP, target override, node FQDN, allocation alias, or global target).'
                : 'Server has no primary allocation port.';

            if ($existing) {
                $existing->update(['last_error' => $message]);
            }

            throw new RuntimeException($message);
        }

        $adoptUnmanaged = $forceAdopt || (bool) $setting->adopt_unmanaged;
        $subdomain = $this->determineDesiredSubdomain($server, $setting, $existing, $domain, $service, $protocol, $target, $port, $adoptUnmanaged);
        $joinHost = "{$subdomain}.{$domain}";
        $fqdn = "{$service}.{$protocol}.{$joinHost}";
        $priority = (int) $setting->default_priority;
        $weight = (int) $setting->default_weight;

        // Fast path: nothing changed locally and we already have a synced CF record ID.
        if (
            !$verifyWithCloudflare
            && $existing
            && !empty($existing->cf_record_id)
            && empty($existing->proxy_host_record_id)
            && empty($existing->last_error)
            && $existing->fqdn === $fqdn
            && $existing->target === $target
            && (int) $existing->port === $port
            && (int) $existing->priority === $priority
            && (int) $existing->weight === $weight
        ) {
            $this->triggerVelocitySyncForServer($server);

            return 'unchanged';
        }

        $action = $this->pushToCloudflare(
            server: $server,
            setting: $setting,
            existing: $existing,
            subdomain: $subdomain,
            domain: $domain,
            service: $service,
            protocol: $protocol,
            fqdn: $fqdn,
            target: $target,
            port: $port,
            priority: $priority,
            weight: $weight,
            verifyWithCloudflare: $verifyWithCloudflare,
            adoptUnmanaged: $adoptUnmanaged,
        );

        $this->triggerVelocitySyncForServer($server);

        return $action;
    }

    /**
     * Allow a client (or admin) to set a custom subdomain for a server.
     */
    public function updateCustomSubdomain(Server $server, string $rawSubdomain): CloudflareSrvRecord
    {
        $setting = CloudflareSrvSetting::current();
        if (!$setting->isConfigured()) {
            throw new RuntimeException('Cloudflare SRV integration is not configured yet.');
        }

        $server->loadMissing(['allocation', 'node', 'egg.nest']);
        if (!$this->isServerEligible($server, $setting)) {
            throw new RuntimeException('Server is not currently deployed or eligible for an SRV record.');
        }

        $serviceProto = $this->resolveServiceProtocol($server, $setting);
        if ($serviceProto === null) {
            throw new RuntimeException('SRV records are disabled for this server\'s egg.');
        }

        [$service, $protocol] = $serviceProto;
        $domain = $this->normalizeDomain((string) $setting->base_domain);
        $subdomain = $this->validateCustomSubdomain($rawSubdomain, $setting, $domain, $service, $protocol, $server->id);

        [$target, $port] = $this->resolveTargetAndPort($server, $setting);
        if ($target === null || $port <= 0) {
            throw new RuntimeException('Server allocation or target hostname is missing.');
        }

        $joinHost = "{$subdomain}.{$domain}";
        $fqdn = "{$service}.{$protocol}.{$joinHost}";
        $existing = CloudflareSrvRecord::query()->where('server_id', $server->id)->first();

        // Check Cloudflare directly so we never hijack an unmanaged manual DNS record.
        $apiToken = (string) $setting->getApiToken();
        $zoneId = (string) $setting->zone_id;
        $cfMatch = $this->cloudflare->findSrvRecord($apiToken, $zoneId, $fqdn);
        if ($cfMatch !== null && (!$existing || $existing->cf_record_id !== ($cfMatch['id'] ?? null))) {
            throw new RuntimeException("The join URL \"{$joinHost}\" is already in use in Cloudflare DNS.");
        }

        $this->pushToCloudflare(
            server: $server,
            setting: $setting,
            existing: $existing,
            subdomain: $subdomain,
            domain: $domain,
            service: $service,
            protocol: $protocol,
            fqdn: $fqdn,
            target: $target,
            port: $port,
            priority: (int) $setting->default_priority,
            weight: (int) $setting->default_weight,
            verifyWithCloudflare: false,
            forceCustom: true,
        );

        $this->triggerVelocitySyncForServer($server);

        return CloudflareSrvRecord::query()->where('server_id', $server->id)->firstOrFail();
    }

    /**
     * Reset a server's subdomain back to the auto-generated server-name slug.
     */
    public function resetToAutoSubdomain(Server $server): CloudflareSrvRecord
    {
        $setting = CloudflareSrvSetting::current();
        if (!$setting->isConfigured()) {
            throw new RuntimeException('Cloudflare SRV integration is not configured yet.');
        }

        $server->loadMissing(['allocation', 'node', 'egg.nest']);
        $serviceProto = $this->resolveServiceProtocol($server, $setting);
        if ($serviceProto === null) {
            throw new RuntimeException('SRV records are disabled for this server\'s egg.');
        }

        [$service, $protocol] = $serviceProto;
        $domain = $this->normalizeDomain((string) $setting->base_domain);
        $existing = CloudflareSrvRecord::query()->where('server_id', $server->id)->first();

        [$target, $port] = $this->resolveTargetAndPort($server, $setting);

        if ($target === null || $port <= 0) {
            throw new RuntimeException('Server allocation or target hostname is missing.');
        }

        $adoptUnmanaged = (bool) $setting->adopt_unmanaged;
        $subdomain = $this->generateUniqueSlugSubdomain(
            $server,
            $setting,
            $domain,
            $service,
            $protocol,
            checkCloudflare: !$adoptUnmanaged,
            target: $target,
            port: $port
        );

        $joinHost = "{$subdomain}.{$domain}";
        $fqdn = "{$service}.{$protocol}.{$joinHost}";

        $this->pushToCloudflare(
            server: $server,
            setting: $setting,
            existing: $existing,
            subdomain: $subdomain,
            domain: $domain,
            service: $service,
            protocol: $protocol,
            fqdn: $fqdn,
            target: $target,
            port: $port,
            priority: (int) $setting->default_priority,
            weight: (int) $setting->default_weight,
            verifyWithCloudflare: false,
            forceCustom: false,
            adoptUnmanaged: $adoptUnmanaged,
        );

        $this->triggerVelocitySyncForServer($server);

        return CloudflareSrvRecord::query()->where('server_id', $server->id)->firstOrFail();
    }

    /**
     * Delete the Cloudflare SRV record and local database entry for a server ID.
     */
    public function deleteForServerId(int $serverId): bool
    {
        $existing = CloudflareSrvRecord::query()->where('server_id', $serverId)->first();
        if (!$existing) {
            $this->triggerVelocityRemoveForServerId($serverId);

            return false;
        }

        $setting = CloudflareSrvSetting::current();
        $this->deleteRecordModel($existing, $setting);

        return true;
    }

    /**
     * Delete a tracked record from Cloudflare and remove its DB row.
     */
    public function deleteRecordModel(CloudflareSrvRecord $record, ?CloudflareSrvSetting $setting = null): void
    {
        $setting ??= CloudflareSrvSetting::current();
        $apiToken = $setting->getApiToken();
        $serverId = (int) $record->server_id;

        if (!empty($apiToken) && !empty($setting->zone_id)) {
            if (!empty($record->cf_record_id)) {
                try {
                    $this->cloudflare->deleteRecord($apiToken, (string) $setting->zone_id, $record->cf_record_id);
                    $this->invalidateZoneCache((string) $setting->zone_id);
                } catch (Throwable $e) {
                    $record->update(['last_error' => $e->getMessage()]);
                    throw $e;
                }
            }

            if (!empty($record->proxy_host_record_id)) {
                try {
                    $this->cloudflare->deleteRecord($apiToken, (string) $setting->zone_id, $record->proxy_host_record_id);
                } catch (Throwable) {
                    // Best-effort cleanup of companion proxy CNAME/A record.
                }
            }
        }

        $record->delete();
        $this->triggerVelocityRemoveForServerId($serverId);
    }

    /**
     * Determine whether an egg is enabled and return [service, protocol], or null if disabled.
     *
     * @return array{0: string, 1: string}|null
     */
    public function resolveServiceProtocol(Server $server, CloudflareSrvSetting $setting): ?array
    {
        $eggConfig = CloudflareSrvEggConfig::query()->where('egg_id', $server->egg_id)->first();
        if ($eggConfig) {
            if (!$eggConfig->enabled && $setting->auto_mode === CloudflareSrvSetting::AUTO_MODE_ENABLED_EGGS) {
                return null;
            }

            return [
                $this->normalizeUnderscorePrefix($eggConfig->service, $setting->default_service ?: '_minecraft'),
                $this->normalizeUnderscorePrefix($eggConfig->protocol, $setting->default_protocol ?: '_tcp'),
            ];
        }

        if ($setting->auto_mode === CloudflareSrvSetting::AUTO_MODE_ALL_EGGS) {
            return [
                $this->normalizeUnderscorePrefix($setting->default_service, '_minecraft'),
                $this->normalizeUnderscorePrefix($setting->default_protocol, '_tcp'),
            ];
        }

        if ($this->isDefaultMinecraftEgg($server->egg)) {
            return [
                $this->normalizeUnderscorePrefix($setting->default_service, '_minecraft'),
                $this->normalizeUnderscorePrefix($setting->default_protocol, '_tcp'),
            ];
        }

        return null;
    }

    /**
     * Resolve the SRV [target, port] pair:
     * - When proxy DNS routing is enabled for this server, uses the Velocity proxy's configured target & port.
     * - Otherwise uses the server's own hosting node target & allocation port.
     *
     * @return array{0: ?string, 1: int}
     */
    public function resolveTargetAndPort(Server $server, CloudflareSrvSetting $setting): array
    {
        $routingProxy = $this->findRoutingProxyForServer($server);
        if ($routingProxy && $routingProxy->server) {
            $routingProxy->server->loadMissing(['allocation', 'node']);
            $proxyTarget = $this->resolveProxyPublicTarget($routingProxy, $setting);
            $proxyPort = (int) ($routingProxy->server->allocation?->port ?? 0);
            if ($proxyTarget !== null && $proxyPort > 0) {
                return [$proxyTarget, $proxyPort];
            }
        }

        return [
            $this->resolveNodeDirectTarget($server, $setting),
            (int) ($server->allocation?->port ?? 0),
        ];
    }

    private function resolveProxyPublicTarget(CloudflareSrvVelocityProxy $proxy, CloudflareSrvSetting $setting): ?string
    {
        $configured = trim((string) ($proxy->proxy_target ?? ''));
        if ($configured !== '') {
            $asHost = $this->sanitizeHostname($configured);
            if ($asHost !== null) {
                return $asHost;
            }

            if (filter_var($configured, FILTER_VALIDATE_IP) !== false) {
                if (isset($this->proxyPublicTargetCache[$proxy->id])) {
                    return $this->proxyPublicTargetCache[$proxy->id];
                }

                $domain = $this->normalizeDomain((string) $setting->base_domain);
                $apiToken = (string) $setting->getApiToken();
                $zoneId = (string) $setting->zone_id;
                if ($domain !== '' && $apiToken !== '' && $zoneId !== '') {
                    $fqdn = "proxy-{$proxy->id}.{$domain}";
                    $type = filter_var($configured, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? 'AAAA' : 'A';
                    $ttl = max(60, (int) $setting->ttl);
                    $existingId = trim((string) ($proxy->wildcard_dns_record_id ?? ''));
                    if ($existingId !== '' && strcasecmp((string) $proxy->wildcard_dns_target, $configured) === 0) {
                        $this->proxyPublicTargetCache[$proxy->id] = $fqdn;

                        return $fqdn;
                    }

                    $matches = $this->cloudflare->findAddressRecords($apiToken, $zoneId, $type, $fqdn);
                    if (!empty($matches)) {
                        $matchedId = (string) ($matches[0]['id'] ?? '');
                        if ($matchedId !== '') {
                            $this->cloudflare->updateAddressRecord($apiToken, $zoneId, $matchedId, $type, $fqdn, $configured, $ttl, false);
                            $proxy->update([
                                'wildcard_dns_record_id' => $matchedId,
                                'wildcard_dns_target' => $configured,
                            ]);
                            $this->proxyPublicTargetCache[$proxy->id] = $fqdn;

                            return $fqdn;
                        }
                    }

                    $created = $this->cloudflare->createAddressRecord($apiToken, $zoneId, $type, $fqdn, $configured, $ttl, false);
                    $createdId = (string) ($created['id'] ?? '');
                    if ($createdId !== '') {
                        $proxy->update([
                            'wildcard_dns_record_id' => $createdId,
                            'wildcard_dns_target' => $configured,
                        ]);
                    }
                    $this->proxyPublicTargetCache[$proxy->id] = $fqdn;

                    return $fqdn;
                }
            }
        }

        if ($proxy->server) {
            return $this->resolveNodeDirectTarget($proxy->server, $setting);
        }

        return null;
    }

    /**
     * Delete any legacy wildcard DNS record created by v1.2.0.
     */
    public function cleanupProxyWildcardDnsRecord(CloudflareSrvVelocityProxy $proxy, ?CloudflareSrvSetting $setting = null): void
    {
        $setting ??= CloudflareSrvSetting::current();
        $recordId = trim((string) ($proxy->wildcard_dns_record_id ?? ''));
        if ($recordId === '') {
            return;
        }

        $apiToken = $setting->getApiToken();
        $zoneId = (string) ($setting->zone_id ?? '');

        if (!empty($apiToken) && $zoneId !== '') {
            try {
                $this->cloudflare->deleteRecord($apiToken, $zoneId, $recordId);
            } catch (Throwable $e) {
                Log::warning('[CloudflareSRV] Failed to delete legacy proxy wildcard DNS record.', [
                    'proxy_id' => $proxy->id,
                    'record_id' => $recordId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $proxy->update([
            'wildcard_dns_record_id' => null,
            'wildcard_dns_target' => null,
        ]);
    }

    /**
     * Resolve the SRV target hostname for a server (never returns a raw IP address).
     */
    public function resolveTarget(Server $server, CloudflareSrvSetting $setting): ?string
    {
        [$target] = $this->resolveTargetAndPort($server, $setting);

        return $target;
    }

    /**
     * Delete an auto-managed node A/AAAA record from Cloudflare when a node's Public IP is cleared.
     */
    public function cleanupNodePublicDnsRecord(CloudflareSrvNodeConfig $nodeConfig, ?CloudflareSrvSetting $setting = null): void
    {
        $setting ??= CloudflareSrvSetting::current();
        $recordId = trim((string) ($nodeConfig->public_dns_record_id ?? ''));
        if ($recordId === '') {
            return;
        }

        $apiToken = $setting->getApiToken();
        $zoneId = (string) ($setting->zone_id ?? '');

        if (!empty($apiToken) && $zoneId !== '') {
            try {
                $this->cloudflare->deleteRecord($apiToken, $zoneId, $recordId);
            } catch (Throwable $e) {
                Log::warning('[CloudflareSRV] Failed to delete cleared node public DNS record.', [
                    'node_id' => $nodeConfig->node_id,
                    'record_id' => $recordId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $nodeConfig->update([
            'public_dns_record_id' => null,
            'public_dns_hostname' => null,
        ]);
        unset($this->nodePublicTargetCache[(int) $nodeConfig->node_id]);
    }

    private function resolveNodeDirectTarget(Server $server, CloudflareSrvSetting $setting): ?string
    {
        $nodeConfig = CloudflareSrvNodeConfig::query()
            ->where('node_id', $server->node_id)
            ->first();

        if ($nodeConfig && !empty($nodeConfig->target_override)) {
            $clean = $this->sanitizeHostname((string) $nodeConfig->target_override);
            if ($clean !== null) {
                return $clean;
            }
        }

        if ($nodeConfig && !empty($nodeConfig->public_ip) && $server->node) {
            $publicTarget = $this->ensureNodePublicTarget($nodeConfig, $server->node, $setting);
            if ($publicTarget !== null) {
                return $publicTarget;
            }
        }

        $alias = $this->sanitizeHostname((string) ($server->allocation?->ip_alias ?? ''));
        $nodeFqdn = $this->sanitizeHostname((string) ($server->node?->fqdn ?? ''));
        $globalTarget = $this->sanitizeHostname((string) ($setting->global_target ?? ''));

        return match ($setting->target_mode) {
            CloudflareSrvSetting::TARGET_MODE_GLOBAL_CUSTOM => $globalTarget ?? $alias ?? $nodeFqdn,
            CloudflareSrvSetting::TARGET_MODE_NODE_FQDN => $nodeFqdn ?? $globalTarget ?? $alias,
            default => $alias ?? $nodeFqdn ?? $globalTarget,
        };
    }

    private function ensureNodePublicTarget(
        CloudflareSrvNodeConfig $nodeConfig,
        Node $node,
        CloudflareSrvSetting $setting
    ): ?string {
        $raw = trim((string) $nodeConfig->public_ip);
        if ($raw === '') {
            return null;
        }

        $asHostname = $this->sanitizeHostname($raw);
        if ($asHostname !== null) {
            return $asHostname;
        }

        if (filter_var($raw, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        if (isset($this->nodePublicTargetCache[$node->id])) {
            return $this->nodePublicTargetCache[$node->id];
        }

        $apiToken = (string) $setting->getApiToken();
        $zoneId = (string) $setting->zone_id;
        $domain = $this->normalizeDomain((string) $setting->base_domain);
        if ($apiToken === '' || $zoneId === '' || $domain === '') {
            return null;
        }

        $type = filter_var($raw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? 'AAAA' : 'A';
        $fqdn = "node-{$node->id}.{$domain}";
        $ttl = max(60, (int) $setting->ttl);

        $recordId = trim((string) ($nodeConfig->public_dns_record_id ?? ''));
        if ($recordId !== '' && strtolower((string) $nodeConfig->public_dns_hostname) === $fqdn) {
            $remote = $this->cloudflare->getRecord($apiToken, $zoneId, $recordId);
            if ($remote !== null && strtoupper((string) ($remote['type'] ?? '')) === $type) {
                $sameIp = strcasecmp((string) ($remote['content'] ?? ''), $raw) === 0;
                $unproxied = ($remote['proxied'] ?? false) === false;
                if ($sameIp && $unproxied) {
                    $this->nodePublicTargetCache[$node->id] = $fqdn;

                    return $fqdn;
                }

                $updated = $this->cloudflare->updateAddressRecord($apiToken, $zoneId, $recordId, $type, $fqdn, $raw, $ttl, false);
                if ($updated !== null) {
                    $this->nodePublicTargetCache[$node->id] = $fqdn;

                    return $fqdn;
                }
            }
        }

        $existing = $this->cloudflare->findAddressRecords($apiToken, $zoneId, $type, $fqdn);
        if (!empty($existing)) {
            $first = $existing[0];
            $matchedId = (string) ($first['id'] ?? '');
            if ($matchedId !== '') {
                $sameIp = strcasecmp((string) ($first['content'] ?? ''), $raw) === 0;
                $unproxied = ($first['proxied'] ?? false) === false;
                if (!$sameIp || !$unproxied) {
                    $this->cloudflare->updateAddressRecord($apiToken, $zoneId, $matchedId, $type, $fqdn, $raw, $ttl, false);
                }

                $nodeConfig->update([
                    'public_dns_record_id' => $matchedId,
                    'public_dns_hostname' => $fqdn,
                ]);
                $this->nodePublicTargetCache[$node->id] = $fqdn;

                return $fqdn;
            }
        }

        $created = $this->cloudflare->createAddressRecord($apiToken, $zoneId, $type, $fqdn, $raw, $ttl, false);
        $createdId = (string) ($created['id'] ?? '');
        if ($createdId !== '') {
            $nodeConfig->update([
                'public_dns_record_id' => $createdId,
                'public_dns_hostname' => $fqdn,
            ]);
            $this->nodePublicTargetCache[$node->id] = $fqdn;

            return $fqdn;
        }

        return null;
    }

    private function findRoutingProxyForServer(Server $server): ?CloudflareSrvVelocityProxy
    {
        $proxies = CloudflareSrvVelocityProxy::query()
            ->with('server')
            ->where('enabled', true)
            ->where('route_dns_through_proxy', true)
            ->get();

        if ($proxies->isEmpty()) {
            return null;
        }

        if (!app(VelocitySyncService::class)->isEggEnabledForVelocity($server)) {
            return null;
        }

        foreach ($proxies as $proxy) {
            if ((int) $proxy->server_id === (int) $server->id) {
                return null;
            }
            if ($proxy->allowsNodeId($server->node_id)) {
                return $proxy;
            }
        }

        return null;
    }

    private function triggerVelocitySyncForServer(Server $server): void
    {
        if ($this->deferVelocitySync) {
            return;
        }

        try {
            app(VelocitySyncService::class)->syncForServer($server);
        } catch (Throwable $e) {
            Log::warning('[CloudflareSRV] Velocity sync after SRV update failed.', [
                'server_id' => $server->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function triggerVelocityRemoveForServerId(int $serverId): void
    {
        if ($this->deferVelocitySync) {
            return;
        }

        try {
            app(VelocitySyncService::class)->removeForServerId($serverId);
        } catch (Throwable $e) {
            Log::warning('[CloudflareSRV] Velocity cleanup after SRV deletion failed.', [
                'server_id' => $serverId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function validateCustomSubdomain(
        string $rawSubdomain,
        CloudflareSrvSetting $setting,
        string $domain,
        string $service,
        string $protocol,
        int $ignoreServerId
    ): string {
        $subdomain = strtolower(trim($rawSubdomain));
        $min = max(1, (int) $setting->min_subdomain_length);
        $max = min(63, max($min, (int) $setting->max_subdomain_length));

        if (strlen($subdomain) < $min || strlen($subdomain) > $max) {
            throw new RuntimeException("Subdomain must be between {$min} and {$max} characters.");
        }

        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $subdomain)) {
            throw new RuntimeException('Subdomain may only contain lowercase letters, numbers, and hyphens (not at start or end).');
        }

        if (in_array($subdomain, $setting->reservedList(), true)) {
            throw new RuntimeException("The subdomain \"{$subdomain}\" is reserved.");
        }

        $conflict = CloudflareSrvRecord::query()
            ->where('domain', $domain)
            ->where('subdomain', $subdomain)
            ->where('service', $service)
            ->where('protocol', $protocol)
            ->where('server_id', '!=', $ignoreServerId)
            ->exists();

        if ($conflict) {
            throw new RuntimeException("The join URL \"{$subdomain}.{$domain}\" is already taken by another server.");
        }

        return $subdomain;
    }

    public function isServerEligible(Server $server, CloudflareSrvSetting $setting): bool
    {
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

        return true;
    }

    public function isDefaultMinecraftEgg(?Egg $egg): bool
    {
        if (!$egg) {
            return false;
        }

        $haystack = strtolower(trim(
            ($egg->name ?? '') . ' ' .
            ($egg->nest?->name ?? '') . ' ' .
            implode(' ', is_array($egg->docker_images) ? $egg->docker_images : [])
        ));

        if (str_contains($haystack, 'bedrock') || str_contains($haystack, 'pocketmine')) {
            return false;
        }

        foreach (['minecraft', 'paper', 'purpur', 'spigot', 'forge', 'fabric', 'velocity', 'bungeecord', 'waterfall', 'folia'] as $keyword) {
            if (str_contains($haystack, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function pushToCloudflare(
        Server $server,
        CloudflareSrvSetting $setting,
        ?CloudflareSrvRecord $existing,
        string $subdomain,
        string $domain,
        string $service,
        string $protocol,
        string $fqdn,
        string $target,
        int $port,
        int $priority,
        int $weight,
        bool $verifyWithCloudflare,
        ?bool $forceCustom = null,
        bool $adoptUnmanaged = false
    ): string {
        $apiToken = (string) $setting->getApiToken();
        $zoneId = (string) $setting->zone_id;
        $ttl = max(60, (int) $setting->ttl);
        $joinHost = "{$subdomain}.{$domain}";
        $isCustom = $forceCustom ?? ($existing?->is_custom ?? false);

        try {
            // Remove any legacy per-client CNAME/A record created by v1.1.1-v1.1.3.
            $proxyHostRecordId = $existing?->proxy_host_record_id;
            if (!empty($proxyHostRecordId)) {
                try {
                    $this->cloudflare->deleteRecord($apiToken, $zoneId, $proxyHostRecordId);
                } catch (Throwable) {
                    // Best-effort cleanup of legacy companion CNAME/A record.
                }
                $proxyHostRecordId = null;
            }

            $cfRecordId = $existing?->cf_record_id;
            $action = 'unchanged';

            if (!empty($cfRecordId)) {
                $needsRemoteCheck = $verifyWithCloudflare
                    || $existing->fqdn !== $fqdn
                    || $existing->target !== $target
                    || (int) $existing->port !== $port
                    || (int) $existing->priority !== $priority
                    || (int) $existing->weight !== $weight
                    || !empty($existing->last_error);

                if ($needsRemoteCheck) {
                    $remote = $verifyWithCloudflare ? $this->cloudflare->getRecord($apiToken, $zoneId, $cfRecordId) : null;
                    if ($verifyWithCloudflare && $remote !== null && $this->remoteMatches($remote, $fqdn, $target, $port, $priority, $weight)) {
                        $action = 'unchanged';
                    } else {
                        try {
                            $updated = $this->cloudflare->updateSrvRecord(
                                $apiToken,
                                $zoneId,
                                $cfRecordId,
                                $service,
                                $protocol,
                                $joinHost,
                                $priority,
                                $weight,
                                $port,
                                $target,
                                $ttl
                            );

                            if ($updated === null) {
                                [$adopted, $adoptedAction] = $this->createOrAdoptRecord($apiToken, $zoneId, $service, $protocol, $joinHost, $fqdn, $priority, $weight, $port, $target, $ttl, $server->id, $adoptUnmanaged);
                                $cfRecordId = (string) ($adopted['id'] ?? '');
                                $action = $adoptedAction;
                            } else {
                                $cfRecordId = (string) ($updated['id'] ?? $cfRecordId);
                                $action = 'updated';
                            }
                            $this->invalidateZoneCache($zoneId);
                        } catch (Throwable $updateErr) {
                            if (!$this->isIdenticalRecordError($updateErr)) {
                                throw $updateErr;
                            }

                            // Duplicate already exists in Cloudflare (code 81058): adopt canonical match & remove duplicate.
                            $staleId = $cfRecordId;
                            $this->invalidateZoneCache($zoneId);
                            [$adopted, $adoptedAction] = $this->createOrAdoptRecord($apiToken, $zoneId, $service, $protocol, $joinHost, $fqdn, $priority, $weight, $port, $target, $ttl, $server->id, true);
                            $cfRecordId = (string) ($adopted['id'] ?? '');
                            $action = $adoptedAction === 'unchanged' ? 'updated' : $adoptedAction;

                            if ($staleId !== '' && $cfRecordId !== '' && $staleId !== $cfRecordId) {
                                try {
                                    $this->cloudflare->deleteRecord($apiToken, $zoneId, $staleId);
                                } catch (Throwable) {
                                    // Best-effort cleanup of duplicate record.
                                }
                            }
                        }
                    }
                }
            } else {
                [$created, $createdAction] = $this->createOrAdoptRecord($apiToken, $zoneId, $service, $protocol, $joinHost, $fqdn, $priority, $weight, $port, $target, $ttl, $server->id, $adoptUnmanaged);
                $cfRecordId = (string) ($created['id'] ?? '');
                $action = $createdAction;
                $this->invalidateZoneCache($zoneId);
            }

            if ($cfRecordId !== '') {
                $this->cleanupDuplicateEndpointRecords($apiToken, $zoneId, $service, $protocol, $target, $port, $cfRecordId, $server->id);
            }

            CloudflareSrvRecord::query()->updateOrCreate(
                ['server_id' => $server->id],
                [
                    'server_uuid' => $server->uuid,
                    'subdomain' => $subdomain,
                    'domain' => $domain,
                    'service' => $service,
                    'protocol' => $protocol,
                    'fqdn' => $fqdn,
                    'target' => $target,
                    'port' => $port,
                    'priority' => $priority,
                    'weight' => $weight,
                    'cf_record_id' => $cfRecordId,
                    'proxy_host_record_id' => $proxyHostRecordId,
                    'is_custom' => $isCustom,
                    'last_error' => null,
                    'last_synced_at' => now(),
                ]
            );

            return $action;
        } catch (Throwable $e) {
            Log::warning('[CloudflareSRV] Sync failed', [
                'server_id' => $server->id,
                'fqdn' => $fqdn,
                'error' => $e->getMessage(),
            ]);

            if ($existing) {
                $existing->update([
                    'proxy_host_record_id' => $proxyHostRecordId ?? $existing->proxy_host_record_id,
                    'last_error' => $e->getMessage(),
                ]);
            } else {
                CloudflareSrvRecord::query()->updateOrCreate(
                    ['server_id' => $server->id],
                    [
                        'server_uuid' => $server->uuid,
                        'subdomain' => $subdomain,
                        'domain' => $domain,
                        'service' => $service,
                        'protocol' => $protocol,
                        'fqdn' => $fqdn,
                        'target' => $target,
                        'port' => $port,
                        'priority' => $priority,
                        'weight' => $weight,
                        'cf_record_id' => null,
                        'is_custom' => $isCustom,
                        'last_error' => $e->getMessage(),
                        'last_synced_at' => null,
                    ]
                );
            }

            throw $e;
        }
    }

    /**
     * @return array{0: array<string, mixed>, 1: 'created'|'updated'|'unchanged'}
     */
    private function createOrAdoptRecord(
        string $apiToken,
        string $zoneId,
        string $service,
        string $protocol,
        string $joinHost,
        string $fqdn,
        int $priority,
        int $weight,
        int $port,
        string $target,
        int $ttl,
        int $serverId,
        bool $adoptUnmanaged = false
    ): array {
        $existingMatches = $this->cloudflare->findSrvRecords($apiToken, $zoneId, $fqdn);
        $unclaimed = [];

        foreach ($existingMatches as $existingCf) {
            $cfId = (string) ($existingCf['id'] ?? '');
            if ($cfId === '') {
                continue;
            }

            $claimedLocally = CloudflareSrvRecord::query()
                ->where('cf_record_id', $cfId)
                ->where('server_id', '!=', $serverId)
                ->exists();

            if ($claimedLocally) {
                continue;
            }

            if ($this->remoteMatches($existingCf, $fqdn, $target, $port, $priority, $weight)) {
                return [$existingCf, 'unchanged'];
            }

            $unclaimed[] = $existingCf;
        }

        if (!empty($existingMatches) && empty($unclaimed)) {
            throw new RuntimeException("Cloudflare SRV record {$fqdn} is already managed by another server.");
        }

        // Prefer any existing record that already targets this exact server host + port.
        foreach ($unclaimed as $candidate) {
            if ($this->remoteMatchesEndpoint($candidate, $fqdn, $target, $port)) {
                $updated = $this->cloudflare->updateSrvRecord(
                    $apiToken,
                    $zoneId,
                    (string) $candidate['id'],
                    $service,
                    $protocol,
                    $joinHost,
                    $priority,
                    $weight,
                    $port,
                    $target,
                    $ttl
                );

                return [$updated ?? $candidate, 'updated'];
            }
        }

        if (!empty($unclaimed)) {
            if (!$adoptUnmanaged) {
                throw new RuntimeException(
                    "An unmanaged Cloudflare SRV record already exists for {$fqdn}. Enable 'Adopt Unmanaged Records' or click 'Adopt & Force Sync' to take ownership."
                );
            }

            $targetRecord = $unclaimed[0];
            $updated = $this->cloudflare->updateSrvRecord(
                $apiToken,
                $zoneId,
                (string) $targetRecord['id'],
                $service,
                $protocol,
                $joinHost,
                $priority,
                $weight,
                $port,
                $target,
                $ttl
            );

            return [$updated ?? $targetRecord, 'updated'];
        }

        // Track by target + port: reuse an existing SRV record pointing to this server's allocation
        // so we never create multiple SRV records for the same server.
        $endpointMatches = $this->findUnclaimedEndpointRecords($apiToken, $zoneId, $service, $protocol, $target, $port, $serverId);
        if (!empty($endpointMatches)) {
            $primaryMatch = $endpointMatches[0];
            $updated = $this->cloudflare->updateSrvRecord(
                $apiToken,
                $zoneId,
                (string) $primaryMatch['id'],
                $service,
                $protocol,
                $joinHost,
                $priority,
                $weight,
                $port,
                $target,
                $ttl
            );

            return [$updated ?? $primaryMatch, 'updated'];
        }

        $created = $this->cloudflare->createSrvRecord(
            $apiToken,
            $zoneId,
            $service,
            $protocol,
            $joinHost,
            $priority,
            $weight,
            $port,
            $target,
            $ttl
        );

        return [$created, 'created'];
    }

    /**
     * Find any unclaimed SRV records in the zone pointing to the exact same (service, protocol, target, port).
     *
     * @return array<int, array<string, mixed>>
     */
    private function findUnclaimedEndpointRecords(
        string $apiToken,
        string $zoneId,
        string $service,
        string $protocol,
        string $target,
        int $port,
        int $serverId
    ): array {
        $matches = [];
        foreach ($this->getZoneSrvRecords($apiToken, $zoneId) as $record) {
            $cfId = (string) ($record['id'] ?? '');
            if ($cfId === '') {
                continue;
            }

            $data = is_array($record['data'] ?? null) ? $record['data'] : [];
            $recTarget = strtolower(rtrim((string) ($data['target'] ?? ''), '.'));
            $recPort = (int) ($data['port'] ?? 0);
            $recService = strtolower((string) ($data['service'] ?? ''));
            $recProto = strtolower((string) ($data['proto'] ?? ''));

            if (
                $recTarget !== strtolower($target)
                || $recPort !== $port
                || $recService !== strtolower($service)
                || $recProto !== strtolower($protocol)
            ) {
                continue;
            }

            $claimedByOther = CloudflareSrvRecord::query()
                ->where('cf_record_id', $cfId)
                ->where('server_id', '!=', $serverId)
                ->exists();

            if (!$claimedByOther) {
                $matches[] = $record;
            }
        }

        return $matches;
    }

    private function cleanupDuplicateEndpointRecords(
        string $apiToken,
        string $zoneId,
        string $service,
        string $protocol,
        string $target,
        int $port,
        string $keepRecordId,
        int $serverId
    ): void {
        $duplicates = $this->findUnclaimedEndpointRecords($apiToken, $zoneId, $service, $protocol, $target, $port, $serverId);
        foreach ($duplicates as $dup) {
            $dupId = (string) ($dup['id'] ?? '');
            if ($dupId === '' || $dupId === $keepRecordId) {
                continue;
            }

            try {
                $this->cloudflare->deleteRecord($apiToken, $zoneId, $dupId);
                $this->invalidateZoneCache($zoneId);
            } catch (Throwable) {
                // Best-effort cleanup of redundant duplicate SRV record.
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getZoneSrvRecords(string $apiToken, string $zoneId): array
    {
        if (!isset($this->zoneSrvCache[$zoneId])) {
            try {
                $this->zoneSrvCache[$zoneId] = $this->cloudflare->listSrvRecords($apiToken, $zoneId);
            } catch (Throwable) {
                $this->zoneSrvCache[$zoneId] = [];
            }
        }

        return $this->zoneSrvCache[$zoneId];
    }

    private function invalidateZoneCache(string $zoneId): void
    {
        unset($this->zoneSrvCache[$zoneId]);
    }

    private function isIdenticalRecordError(Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, '81058')
            || str_contains($msg, '81057')
            || str_contains($msg, 'identical record')
            || str_contains($msg, 'already exists');
    }

    private function remoteMatchesEndpoint(array $remote, string $fqdn, string $target, int $port): bool
    {
        $data = is_array($remote['data'] ?? null) ? $remote['data'] : [];

        return strtolower((string) ($remote['name'] ?? '')) === strtolower($fqdn)
            && strtolower(rtrim((string) ($data['target'] ?? ''), '.')) === strtolower($target)
            && (int) ($data['port'] ?? 0) === $port;
    }

    private function remoteMatches(array $remote, string $fqdn, string $target, int $port, int $priority, int $weight): bool
    {
        $data = is_array($remote['data'] ?? null) ? $remote['data'] : [];

        return $this->remoteMatchesEndpoint($remote, $fqdn, $target, $port)
            && (int) ($data['priority'] ?? -1) === $priority
            && (int) ($data['weight'] ?? -1) === $weight;
    }

    private function determineDesiredSubdomain(
        Server $server,
        CloudflareSrvSetting $setting,
        ?CloudflareSrvRecord $existing,
        string $domain,
        string $service,
        string $protocol,
        string $target,
        int $port,
        bool $adoptUnmanaged
    ): string {
        if ($existing) {
            if ($existing->is_custom) {
                return $existing->subdomain;
            }

            // If a previous auto-sync failed because of an unmanaged conflict and adopt mode is off,
            // pick a clean non-conflicting slug rather than staying stuck on the errored name.
            $shouldRepickOnConflict = !$adoptUnmanaged
                && empty($existing->cf_record_id)
                && !empty($existing->last_error);

            if (!$setting->sync_on_rename && !$shouldRepickOnConflict) {
                return $existing->subdomain;
            }
        }

        return $this->generateUniqueSlugSubdomain(
            $server,
            $setting,
            $domain,
            $service,
            $protocol,
            checkCloudflare: !$adoptUnmanaged,
            target: $target,
            port: $port
        );
    }

    private function generateUniqueSlugSubdomain(
        Server $server,
        CloudflareSrvSetting $setting,
        string $domain,
        string $service,
        string $protocol,
        bool $checkCloudflare = false,
        ?string $target = null,
        int $port = 0
    ): string {
        $min = max(1, (int) $setting->min_subdomain_length);
        $max = min(63, max($min, (int) $setting->max_subdomain_length));

        $slug = strtolower(Str::ascii((string) $server->name));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');

        if ($slug === '' || strlen($slug) < $min) {
            $slug = 'srv-' . strtolower((string) $server->uuidShort);
        }

        $base = trim(substr($slug, 0, $max), '-');
        if ($base === '' || strlen($base) < $min) {
            $base = substr('srv-' . strtolower((string) $server->uuidShort), 0, $max);
        }

        $reserved = $setting->reservedList();
        $apiToken = $checkCloudflare ? (string) $setting->getApiToken() : '';
        $zoneId = $checkCloudflare ? (string) $setting->zone_id : '';
        $cfProbes = 0;

        return DB::transaction(function () use ($base, $max, $reserved, $domain, $service, $protocol, $server, $checkCloudflare, $apiToken, $zoneId, $target, $port, &$cfProbes): string {
            $candidate = $base;
            $attempt = 1;

            while (true) {
                $takenLocally = in_array($candidate, $reserved, true)
                    || CloudflareSrvRecord::query()
                        ->where('domain', $domain)
                        ->where('subdomain', $candidate)
                        ->where('service', $service)
                        ->where('protocol', $protocol)
                        ->where('server_id', '!=', $server->id)
                        ->exists();

                $takenRemotely = false;
                if (!$takenLocally && $checkCloudflare && $apiToken !== '' && $zoneId !== '' && $cfProbes < 8) {
                    $cfProbes++;
                    $fqdn = "{$service}.{$protocol}.{$candidate}.{$domain}";
                    try {
                        $remoteMatches = $this->cloudflare->findSrvRecords($apiToken, $zoneId, $fqdn);
                        foreach ($remoteMatches as $remote) {
                            // If a remote record already points to this exact server endpoint, we can adopt it.
                            if ($target !== null && $port > 0 && $this->remoteMatchesEndpoint($remote, $fqdn, $target, $port)) {
                                $takenRemotely = false;
                                break;
                            }
                            $takenRemotely = true;
                        }
                    } catch (Throwable) {
                        $takenRemotely = false;
                    }
                }

                if (!$takenLocally && !$takenRemotely) {
                    break;
                }

                $attempt++;
                if ($attempt > 50) {
                    $suffix = '-' . strtolower((string) $server->uuidShort);
                    $prefixMax = max(1, $max - strlen($suffix));
                    $candidate = trim(substr($base, 0, $prefixMax), '-') . $suffix;
                    break;
                }

                $suffix = '-' . $attempt;
                $prefixMax = max(1, $max - strlen($suffix));
                $candidate = trim(substr($base, 0, $prefixMax), '-') . $suffix;
            }

            return $candidate;
        });
    }

    private function sanitizeHostname(string $value): ?string
    {
        $clean = strtolower(trim($value));
        $clean = preg_replace('#^https?://#', '', $clean) ?? $clean;
        $clean = explode('/', $clean)[0];
        $clean = explode(':', $clean)[0];
        $clean = rtrim($clean, '.');

        if ($clean === '' || filter_var($clean, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        if (filter_var($clean, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false || !str_contains($clean, '.')) {
            return null;
        }

        return $clean;
    }

    private function normalizeDomain(string $domain): string
    {
        return rtrim(strtolower(trim($domain)), '.');
    }

    private function normalizeUnderscorePrefix(string $value, string $fallback): string
    {
        $clean = strtolower(trim($value));
        if ($clean === '') {
            $clean = $fallback;
        }

        return str_starts_with($clean, '_') ? $clean : '_' . $clean;
    }
}
