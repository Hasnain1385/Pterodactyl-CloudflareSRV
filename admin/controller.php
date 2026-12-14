<?php

namespace Pterodactyl\Http\Controllers\Admin\Extensions\cloudflaresrv;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\Factory as ViewFactory;
use Illuminate\View\View;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvEggConfig;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvNodeConfig;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvRecord;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvSetting;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvVelocityEntry;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvVelocityProxy;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\CloudflareApiClient;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\SrvSyncService;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\UpdateService;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\VelocitySyncService;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Admin\BlueprintAdminLibrary as BlueprintExtensionLibrary;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use RuntimeException;
use Throwable;

class cloudflaresrvExtensionController extends Controller
{
    public function __construct(
        private ViewFactory $view,
        private BlueprintExtensionLibrary $blueprint,
        private CloudflareApiClient $cloudflare,
        private SrvSyncService $syncService,
        private UpdateService $updateService,
        private VelocitySyncService $velocitySync,
    ) {
    }

    public function index(Request $request): View
    {
        $setting = CloudflareSrvSetting::current();
        $nests = Nest::query()->with(['eggs' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get();
        $eggConfigs = CloudflareSrvEggConfig::query()->get()->keyBy('egg_id');
        $nodes = Node::query()->orderBy('name')->get();
        $nodeConfigs = CloudflareSrvNodeConfig::query()->get()->keyBy('node_id');

        $search = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $recordsQuery = CloudflareSrvRecord::query()->with(['server.node', 'server.allocation']);
        if ($search !== '') {
            $recordsQuery->where(function ($q) use ($search) {
                $q->where('subdomain', 'like', "%{$search}%")
                    ->orWhere('fqdn', 'like', "%{$search}%")
                    ->orWhere('target', 'like', "%{$search}%")
                    ->orWhere('server_uuid', 'like', "%{$search}%")
                    ->orWhereHas('server', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($statusFilter === 'errors') {
            $recordsQuery->whereNotNull('last_error')->where('last_error', '!=', '');
        } elseif ($statusFilter === 'synced') {
            $recordsQuery->whereNotNull('cf_record_id')->where(function ($q) {
                $q->whereNull('last_error')->orWhere('last_error', '');
            });
        }

        $records = $recordsQuery->orderByDesc('updated_at')->paginate(20)->withQueryString();

        $totalRecords = CloudflareSrvRecord::query()->count();
        $errorRecords = CloudflareSrvRecord::query()
            ->whereNotNull('last_error')
            ->where('last_error', '!=', '')
            ->count();
        $syncedRecords = CloudflareSrvRecord::query()
            ->whereNotNull('cf_record_id')
            ->where(function ($q) {
                $q->whereNull('last_error')->orWhere('last_error', '');
            })
            ->count();

        $defaultEnabledMap = [];
        $defaultVelocityEggMap = [];
        foreach ($nests as $nest) {
            foreach ($nest->eggs as $egg) {
                $egg->setRelation('nest', $nest);
                $defaultEnabledMap[$egg->id] = $this->syncService->isDefaultMinecraftEgg($egg);
                $defaultVelocityEggMap[$egg->id] = $this->velocitySync->isDefaultVelocityBackendEgg($egg);
            }
        }

        $velocityProxies = CloudflareSrvVelocityProxy::query()
            ->with(['server.node', 'server.allocation'])
            ->withCount('entries')
            ->orderBy('id')
            ->get();

        $velocityEntries = CloudflareSrvVelocityEntry::query()
            ->with(['proxy', 'server.node'])
            ->orderBy('proxy_id')
            ->orderBy('velocity_key')
            ->get();

        $velocityEntriesByServer = $velocityEntries->groupBy('server_id');

        $panelServers = Server::query()
            ->with(['node', 'allocation', 'egg'])
            ->orderBy('name')
            ->get();

        $activeTab = (string) $request->query('tab', '');
        if ($activeTab === '') {
            if ($search !== '' || $statusFilter !== '' || $request->has('page')) {
                $activeTab = 'records';
            } else {
                $activeTab = 'config';
            }
        }

        return $this->view->make('admin.extensions.cloudflaresrv.index', [
            'blueprint' => $this->blueprint,
            'setting' => $setting,
            'hasToken' => $setting->hasApiToken(),
            'nests' => $nests,
            'eggConfigs' => $eggConfigs,
            'defaultEnabledMap' => $defaultEnabledMap,
            'defaultVelocityEggMap' => $defaultVelocityEggMap,
            'nodes' => $nodes,
            'nodeConfigs' => $nodeConfigs,
            'records' => $records,
            'velocityProxies' => $velocityProxies,
            'velocityEntries' => $velocityEntries,
            'velocityEntriesByServer' => $velocityEntriesByServer,
            'panelServers' => $panelServers,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'activeTab' => $activeTab,
            'installedVersion' => $this->updateService->getInstalledVersion(),
            'updateInfo' => session('updateInfo'),
            'stats' => [
                'total' => $totalRecords,
                'synced' => $syncedRecords,
                'errors' => $errorRecords,
                'nodes' => $nodes->count(),
                'velocity_proxies' => $velocityProxies->where('enabled', true)->count(),
                'velocity_entries' => $velocityEntries->count(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless((bool) $request->user()?->root_admin, 403);

        $action = (string) $request->input('_action', 'save_settings');

        return match ($action) {
            'test_connection' => $this->handleTestConnection(),
            'sync_now' => $this->handleSyncAll(false, false),
            'verify_sync' => $this->handleSyncAll(true, false),
            'adopt_all' => $this->handleSyncAll(true, true),
            'resync_record' => $this->handleResyncRecord($request, false),
            'adopt_record' => $this->handleResyncRecord($request, true),
            'delete_record' => $this->handleDeleteRecord($request),
            'check_updates' => $this->handleCheckUpdates(),
            'apply_update' => $this->handleApplyUpdate($request),
            'save_updater' => $this->handleSaveUpdater($request),
            'save_velocity_proxy' => $this->handleSaveVelocityProxy($request),
            'toggle_velocity_proxy' => $this->handleToggleVelocityProxy($request),
            'delete_velocity_proxy' => $this->handleDeleteVelocityProxy($request),
            'sync_velocity_now' => $this->handleSyncVelocityNow($request),
            'reload_velocity_now' => $this->handleReloadVelocityNow($request),
            default => $this->handleSaveSettings($request),
        };
    }

    private function handleSaveSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'api_token' => ['nullable', 'string', 'max:512'],
            'clear_api_token' => ['nullable', 'boolean'],
            'zone_id' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9]*$/'],
            'base_domain' => ['nullable', 'string', 'max:255'],
            'default_service' => ['required', 'string', 'max:32', 'regex:/^_?[a-zA-Z0-9-]+$/'],
            'default_protocol' => ['required', 'in:_tcp,_udp,tcp,udp'],
            'default_priority' => ['required', 'integer', 'min:0', 'max:65535'],
            'default_weight' => ['required', 'integer', 'min:0', 'max:65535'],
            'ttl' => ['required', 'integer', 'min:60', 'max:86400'],
            'target_mode' => ['required', 'in:allocation_alias_then_node,node_fqdn,global_custom'],
            'global_target' => ['nullable', 'string', 'max:255'],
            'auto_mode' => ['required', 'in:enabled_eggs,all_eggs'],
            'sync_on_rename' => ['nullable', 'boolean'],
            'remove_on_suspend' => ['nullable', 'boolean'],
            'adopt_unmanaged' => ['nullable', 'boolean'],
            'min_subdomain_length' => ['required', 'integer', 'min:1', 'max:32'],
            'max_subdomain_length' => ['required', 'integer', 'min:1', 'max:63', 'gte:min_subdomain_length'],
            'reserved_subdomains' => ['nullable', 'string', 'max:4000'],
            'eggs' => ['nullable', 'array'],
            'nodes' => ['nullable', 'array'],
        ]);

        $setting = CloudflareSrvSetting::current();

        $baseDomain = rtrim(strtolower(trim((string) ($validated['base_domain'] ?? ''))), '.');
        $globalTarget = rtrim(strtolower(trim((string) ($validated['global_target'] ?? ''))), '.');
        $service = strtolower(trim((string) $validated['default_service']));
        $protocol = strtolower(trim((string) $validated['default_protocol']));

        $setting->enabled = $request->boolean('enabled');
        $setting->zone_id = trim((string) ($validated['zone_id'] ?? '')) ?: null;
        $setting->base_domain = $baseDomain !== '' ? $baseDomain : null;
        $setting->default_service = str_starts_with($service, '_') ? $service : '_' . $service;
        $setting->default_protocol = str_starts_with($protocol, '_') ? $protocol : '_' . $protocol;
        $setting->default_priority = (int) $validated['default_priority'];
        $setting->default_weight = (int) $validated['default_weight'];
        $setting->ttl = (int) $validated['ttl'];
        $setting->target_mode = (string) $validated['target_mode'];
        $setting->global_target = $globalTarget !== '' ? $globalTarget : null;
        $setting->auto_mode = (string) $validated['auto_mode'];
        $setting->sync_on_rename = $request->boolean('sync_on_rename');
        $setting->remove_on_suspend = $request->boolean('remove_on_suspend');
        $setting->adopt_unmanaged = $request->boolean('adopt_unmanaged');
        $setting->min_subdomain_length = (int) $validated['min_subdomain_length'];
        $setting->max_subdomain_length = (int) $validated['max_subdomain_length'];
        $setting->reserved_subdomains = (string) ($validated['reserved_subdomains'] ?? '');

        if ($request->boolean('clear_api_token')) {
            $setting->api_token_encrypted = null;
        } elseif (!empty($validated['api_token'])) {
            $setting->setApiToken((string) $validated['api_token']);
        }

        $setting->save();

        // Save per-egg rules.
        $eggInputs = $request->input('eggs', []);
        if (is_array($eggInputs)) {
            foreach ($eggInputs as $eggId => $cfg) {
                if (!is_numeric($eggId) || !is_array($cfg)) {
                    continue;
                }

                $eggService = strtolower(trim((string) ($cfg['service'] ?? $setting->default_service)));
                $eggProtocol = strtolower(trim((string) ($cfg['protocol'] ?? $setting->default_protocol)));
                if ($eggService === '') {
                    $eggService = $setting->default_service;
                }
                if (!str_starts_with($eggService, '_')) {
                    $eggService = '_' . $eggService;
                }
                if (!in_array($eggProtocol, ['_tcp', '_udp'], true)) {
                    $eggProtocol = $eggProtocol === 'udp' || $eggProtocol === '_udp' ? '_udp' : '_tcp';
                }

                CloudflareSrvEggConfig::query()->updateOrCreate(
                    ['egg_id' => (int) $eggId],
                    [
                        'enabled' => !empty($cfg['enabled']),
                        'service' => substr($eggService, 0, 32),
                        'protocol' => $eggProtocol,
                        'velocity_enabled' => !empty($cfg['velocity_enabled']),
                    ]
                );
            }
        }

        // Save per-node public IP, local/GRE IP, and target overrides.
        $nodeInputs = $request->input('nodes', []);
        if (is_array($nodeInputs)) {
            foreach ($nodeInputs as $nodeId => $cfg) {
                if (!is_numeric($nodeId) || !is_array($cfg)) {
                    continue;
                }

                $override = rtrim(strtolower(trim((string) ($cfg['target_override'] ?? ''))), '.');
                $publicIp = rtrim(strtolower(trim((string) ($cfg['public_ip'] ?? ''))), '.');
                $localIp = trim((string) ($cfg['local_ip_override'] ?? ''));

                if ($publicIp !== '') {
                    $isValidIp = filter_var($publicIp, FILTER_VALIDATE_IP) !== false;
                    $isValidHost = filter_var($publicIp, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false && str_contains($publicIp, '.');
                    if (!$isValidIp && !$isValidHost) {
                        return $this->redirectBack('routing')->with(
                            'error',
                            "Invalid Node Public IP / Hostname \"{$publicIp}\" for node #{$nodeId}."
                        );
                    }
                }

                if ($localIp !== '' && filter_var($localIp, FILTER_VALIDATE_IP) === false && preg_match('/[\s\/:]/', $localIp)) {
                    return $this->redirectBack('routing')->with(
                        'error',
                        "Invalid Local / GRE IP \"{$localIp}\" for node #{$nodeId}."
                    );
                }

                $existingNodeCfg = CloudflareSrvNodeConfig::query()->where('node_id', (int) $nodeId)->first();
                $nodeConfig = CloudflareSrvNodeConfig::query()->updateOrCreate(
                    ['node_id' => (int) $nodeId],
                    [
                        'target_override' => $override !== '' ? substr($override, 0, 255) : null,
                        'public_ip' => $publicIp !== '' ? substr($publicIp, 0, 255) : null,
                        'local_ip_override' => $localIp !== '' ? substr($localIp, 0, 64) : null,
                    ]
                );

                // Clean up auto-managed Cloudflare A/AAAA record if Public IP was cleared or switched to a hostname.
                if (
                    $existingNodeCfg
                    && !empty($existingNodeCfg->public_dns_record_id)
                    && ($publicIp === '' || filter_var($publicIp, FILTER_VALIDATE_IP) === false)
                ) {
                    $this->syncService->cleanupNodePublicDnsRecord($nodeConfig, $setting);
                }
            }
        }

        $returnTab = in_array((string) $request->input('_tab', 'config'), ['config', 'routing', 'velocity', 'records'], true)
            ? (string) $request->input('_tab', 'config')
            : 'config';

        if ($returnTab === 'routing' && CloudflareSrvVelocityProxy::query()->where('enabled', true)->exists()) {
            try {
                $this->velocitySync->syncAllProxies();
            } catch (Throwable) {
                // Non-fatal: cron will retry if Wings is temporarily offline.
            }
        }

        return $this->redirectBack($returnTab)->with('success', 'Cloudflare SRV settings saved successfully.');
    }

    private function handleTestConnection(): RedirectResponse
    {
        $setting = CloudflareSrvSetting::current();
        $token = $setting->getApiToken();

        if (empty($token) || empty($setting->zone_id)) {
            return $this->redirectBack('config')->with('error', 'Save both a Cloudflare API Token and Zone ID before testing the connection.');
        }

        try {
            $zone = $this->cloudflare->verifyZone($token, (string) $setting->zone_id);

            return $this->redirectBack('config')->with(
                'success',
                sprintf('Connected to Cloudflare Zone "%s" (ID: %s, Status: %s).', $zone['name'], $zone['id'], $zone['status'])
            );
        } catch (Throwable $e) {
            return $this->redirectBack('config')->with('error', 'Cloudflare connection failed: ' . $e->getMessage());
        }
    }

    private function handleSyncAll(bool $verifyWithCloudflare, bool $forceAdopt): RedirectResponse
    {
        $setting = CloudflareSrvSetting::current();
        if (!$setting->isConfigured()) {
            return $this->redirectBack('config')->with('error', 'Enable the integration and configure API Token, Zone ID, and Base Domain first.');
        }

        $summary = $this->syncService->reconcileAll($verifyWithCloudflare, $forceAdopt);
        $message = sprintf(
            'Sync complete: %d created, %d updated, %d deleted, %d unchanged, %d skipped.',
            $summary['created'],
            $summary['updated'],
            $summary['deleted'],
            $summary['unchanged'],
            $summary['skipped']
        );

        if (!empty($summary['velocity']) && ($summary['velocity']['proxies'] ?? 0) > 0) {
            $v = $summary['velocity'];
            $message .= sprintf(
                ' Velocity: %d proxy(s) synced, %d server(s) registered, %d reloaded.',
                $v['proxies'] ?? 0,
                $v['servers_registered'] ?? 0,
                $v['reloaded'] ?? 0
            );
        }

        if (!empty($summary['errors'])) {
            return $this->redirectBack('records')
                ->with('success', $message)
                ->with('error', 'Some servers failed to sync: ' . implode(' | ', array_slice($summary['errors'], 0, 5)));
        }

        return $this->redirectBack('records')->with('success', $message);
    }

    private function handleResyncRecord(Request $request, bool $forceAdopt): RedirectResponse
    {
        $serverId = (int) $request->input('server_id');
        $server = Server::query()->find($serverId);
        if (!$server) {
            try {
                $this->syncService->deleteForServerId($serverId);

                return $this->redirectBack('records')->with('success', "Removed orphan SRV record for deleted server #{$serverId}.");
            } catch (Throwable $e) {
                return $this->redirectBack('records')->with('error', "Failed to remove orphan SRV record for server #{$serverId}: " . $e->getMessage());
            }
        }

        try {
            $result = $this->syncService->syncServer($server, true, $forceAdopt);
            $verb = $forceAdopt ? 'adopt & sync' : 'sync';

            return $this->redirectBack('records')->with('success', "Server #{$serverId} {$verb} result: {$result}.");
        } catch (Throwable $e) {
            return $this->redirectBack('records')->with('error', "Failed to sync server #{$serverId}: " . $e->getMessage());
        }
    }

    private function handleDeleteRecord(Request $request): RedirectResponse
    {
        $record = CloudflareSrvRecord::query()->find((int) $request->input('record_id'));
        if (!$record) {
            return $this->redirectBack('records')->with('error', 'SRV record not found.');
        }

        try {
            $this->syncService->deleteRecordModel($record);

            return $this->redirectBack('records')->with('success', "Deleted SRV record {$record->fqdn}.");
        } catch (Throwable $e) {
            return $this->redirectBack('records')->with('error', 'Failed to delete SRV record from Cloudflare: ' . $e->getMessage());
        }
    }

    private function handleCheckUpdates(): RedirectResponse
    {
        try {
            $info = $this->updateService->checkForUpdates(true);
            $msg = $info['update_available']
                ? "Update available: v{$info['latest_version']} (currently running v{$info['current_version']})."
                : "You are running the latest version (v{$info['current_version']}).";

            return $this->redirectBack('updates')
                ->with('success', $msg)
                ->with('updateInfo', $info);
        } catch (Throwable $e) {
            return $this->redirectBack('updates')->with('error', 'Failed to check GitHub updates: ' . $e->getMessage());
        }
    }

    private function handleApplyUpdate(Request $request): RedirectResponse
    {
        try {
            $force = $request->boolean('force');
            $result = $this->updateService->applyUpdate($force);

            return $this->redirectBack('updates')->with('success', $result['message']);
        } catch (Throwable $e) {
            return $this->redirectBack('updates')->with('error', 'Update failed: ' . $e->getMessage());
        }
    }

    private function handleSaveUpdater(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'github_repo' => ['nullable', 'string', 'max:160'],
            'auto_update' => ['nullable', 'boolean'],
        ]);

        try {
            $repo = $this->updateService->normalizeRepo($validated['github_repo'] ?? null);
        } catch (RuntimeException $e) {
            return $this->redirectBack('updates')->with('error', $e->getMessage());
        }

        $setting = CloudflareSrvSetting::current();
        $setting->github_repo = $repo;
        $setting->auto_update = $request->boolean('auto_update');
        $setting->save();

        return $this->redirectBack('updates')->with('success', 'GitHub update settings saved.');
    }

    private function handleSaveVelocityProxy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'server_id' => ['required', 'integer', 'exists:servers,id'],
            'name' => ['nullable', 'string', 'max:120'],
            'proxy_target' => ['nullable', 'string', 'max:255'],
            'config_path' => ['nullable', 'string', 'max:255'],
            'reload_command' => ['nullable', 'string', 'max:255'],
            'enabled' => ['nullable', 'boolean'],
            'auto_reload' => ['nullable', 'boolean'],
            'route_dns_through_proxy' => ['nullable', 'boolean'],
            'clean_placeholders' => ['nullable', 'boolean'],
            'enable_ping_passthrough' => ['nullable', 'boolean'],
            'forwarding_mode' => ['nullable', 'in:none,legacy,bungeeguard,modern'],
            'auto_configure_backends' => ['nullable', 'boolean'],
            'node_ids' => ['nullable', 'array'],
            'node_ids.*' => ['integer'],
        ]);

        $server = Server::query()->with('node')->findOrFail((int) $validated['server_id']);
        $name = trim((string) ($validated['name'] ?? ''));
        if ($name === '') {
            $name = $server->name . ' (' . ($server->node?->name ?? 'Node #' . $server->node_id) . ')';
        }

        $proxyTarget = rtrim(strtolower(trim((string) ($validated['proxy_target'] ?? ''))), '.');
        if ($proxyTarget !== '') {
            $isValidIp = filter_var($proxyTarget, FILTER_VALIDATE_IP) !== false;
            $isValidHost = filter_var($proxyTarget, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false && str_contains($proxyTarget, '.');
            if (!$isValidIp && !$isValidHost) {
                return $this->redirectBack('velocity')->with(
                    'error',
                    "Invalid Velocity Proxy Target \"{$proxyTarget}\". Enter a valid hostname (e.g. node2.sastahost.qzz.io) or public IP."
                );
            }
        }

        $configPath = ltrim(trim((string) ($validated['config_path'] ?? 'velocity.toml')), '/');
        if ($configPath === '' || str_contains($configPath, '..')) {
            return $this->redirectBack('velocity')->with('error', 'Invalid Velocity config path.');
        }

        $reloadCommand = trim((string) ($validated['reload_command'] ?? 'velocity reload'));
        $nodeIds = array_values(array_unique(array_map('intval', $validated['node_ids'] ?? [])));

        $existingProxy = CloudflareSrvVelocityProxy::query()->where('server_id', $server->id)->first();
        $wasRoutingDns = (bool) ($existingProxy?->route_dns_through_proxy ?? false);
        $prevProxyTarget = (string) ($existingProxy?->proxy_target ?? '');

        $proxy = CloudflareSrvVelocityProxy::query()->updateOrCreate(
            ['server_id' => $server->id],
            [
                'name' => substr($name, 0, 120),
                'proxy_target' => $proxyTarget !== '' ? substr($proxyTarget, 0, 255) : null,
                'enabled' => $request->has('enabled') ? $request->boolean('enabled') : true,
                'config_path' => $configPath,
                'reload_command' => $reloadCommand !== '' ? $reloadCommand : 'velocity reload',
                'auto_reload' => $request->has('auto_reload') ? $request->boolean('auto_reload') : true,
                'route_dns_through_proxy' => $request->boolean('route_dns_through_proxy'),
                'clean_placeholders' => $request->has('clean_placeholders') ? $request->boolean('clean_placeholders') : true,
                'enable_ping_passthrough' => $request->has('enable_ping_passthrough') ? $request->boolean('enable_ping_passthrough') : true,
                'forwarding_mode' => (string) ($validated['forwarding_mode'] ?? CloudflareSrvVelocityProxy::FORWARDING_MODERN),
                'auto_configure_backends' => $request->has('auto_configure_backends') ? $request->boolean('auto_configure_backends') : true,
                'node_ids_json' => !empty($nodeIds) ? $nodeIds : null,
            ]
        );

        $dnsRoutingChanged = ($wasRoutingDns !== ($proxy->enabled && $proxy->route_dns_through_proxy))
            || ($proxy->enabled && $proxy->route_dns_through_proxy && strcasecmp($prevProxyTarget, (string) ($proxy->proxy_target ?? '')) !== 0);

        try {
            if ($proxy->enabled) {
                $res = $this->velocitySync->syncProxy($proxy, true);
                if ($dnsRoutingChanged) {
                    if (!$proxy->route_dns_through_proxy) {
                        $this->syncService->cleanupProxyWildcardDnsRecord($proxy);
                    }
                    $this->syncService->reconcileAll();
                }
                $statusMsg = $res['changed']
                    ? "Saved Velocity proxy '{$proxy->name}' and synced {$res['servers_registered']} server(s)."
                    : "Saved Velocity proxy '{$proxy->name}' ({$res['servers_registered']} server(s) already up to date).";
                if ($res['reload_note'] !== '') {
                    $statusMsg .= ' ' . $res['reload_note'];
                }

                return $this->redirectBack('velocity')->with('success', $statusMsg);
            }

            $res = $this->velocitySync->purgeProxy($proxy);
            $this->syncService->cleanupProxyWildcardDnsRecord($proxy);
            if ($dnsRoutingChanged) {
                $this->syncService->reconcileAll();
            }
            $statusMsg = "Saved Velocity proxy '{$proxy->name}' (disabled) and removed managed entries from {$proxy->config_path}.";
            if ($res['reload_note'] !== '') {
                $statusMsg .= ' ' . $res['reload_note'];
            }

            return $this->redirectBack('velocity')->with('success', $statusMsg);
        } catch (Throwable $e) {
            return $this->redirectBack('velocity')
                ->with('success', "Saved Velocity proxy '{$proxy->name}'.")
                ->with('error', 'Sync warning: ' . $e->getMessage());
        }
    }

    private function handleToggleVelocityProxy(Request $request): RedirectResponse
    {
        $proxy = CloudflareSrvVelocityProxy::query()->find((int) $request->input('proxy_id'));
        if (!$proxy) {
            return $this->redirectBack('velocity')->with('error', 'Velocity proxy not found.');
        }

        $proxy->enabled = !$proxy->enabled;
        $proxy->save();

        if ($proxy->enabled) {
            try {
                $res = $this->velocitySync->syncProxy($proxy);
                if ($proxy->route_dns_through_proxy) {
                    $this->syncService->reconcileAll();
                }

                return $this->redirectBack('velocity')->with(
                    'success',
                    "Enabled '{$proxy->name}' and synced {$res['servers_registered']} server(s)."
                );
            } catch (Throwable $e) {
                return $this->redirectBack('velocity')
                    ->with('success', "Enabled '{$proxy->name}'.")
                    ->with('error', 'Sync failed: ' . $e->getMessage());
            }
        }

        $warning = null;
        try {
            $res = $this->velocitySync->purgeProxy($proxy);
            $this->syncService->cleanupProxyWildcardDnsRecord($proxy);
            if ($proxy->route_dns_through_proxy) {
                $this->syncService->reconcileAll();
            }
            $msg = "Disabled '{$proxy->name}' and removed managed entries from {$proxy->config_path}.";
            if ($res['reload_note'] !== '') {
                $msg .= ' ' . $res['reload_note'];
            }

            return $this->redirectBack('velocity')->with('success', $msg);
        } catch (Throwable $e) {
            $warning = 'Could not clean velocity.toml automatically: ' . $e->getMessage();
        }

        return $this->redirectBack('velocity')
            ->with('success', "Disabled Velocity proxy '{$proxy->name}'.")
            ->with('error', $warning);
    }

    private function handleDeleteVelocityProxy(Request $request): RedirectResponse
    {
        $proxy = CloudflareSrvVelocityProxy::query()->find((int) $request->input('proxy_id'));
        if (!$proxy) {
            return $this->redirectBack('velocity')->with('error', 'Velocity proxy not found.');
        }

        $name = $proxy->name;
        $wasRoutingDns = (bool) $proxy->route_dns_through_proxy;
        $warning = null;

        try {
            $this->velocitySync->purgeProxy($proxy);
        } catch (Throwable $e) {
            $warning = 'Removed proxy from panel, but could not clean velocity.toml via Wings: ' . $e->getMessage();
        }

        $this->syncService->cleanupProxyWildcardDnsRecord($proxy);
        $proxy->delete();

        if ($wasRoutingDns) {
            try {
                $this->syncService->reconcileAll();
            } catch (Throwable) {
                // Non-fatal; cron will reconcile DNS.
            }
        }

        $redirect = $this->redirectBack('velocity')->with('success', "Removed Velocity proxy '{$name}' and cleaned its managed entries.");
        if ($warning !== null) {
            $redirect->with('error', $warning);
        }

        return $redirect;
    }

    private function handleSyncVelocityNow(Request $request): RedirectResponse
    {
        $proxyId = (int) $request->input('proxy_id', 0);
        if ($proxyId > 0) {
            $proxy = CloudflareSrvVelocityProxy::query()->find($proxyId);
            if (!$proxy) {
                return $this->redirectBack('velocity')->with('error', 'Velocity proxy not found.');
            }

            try {
                $res = $this->velocitySync->syncProxy($proxy, true);
                $msg = $res['changed']
                    ? "Synced '{$proxy->name}': {$res['servers_registered']} server(s) written to {$proxy->config_path}."
                    : "'{$proxy->name}' is already up to date ({$res['servers_registered']} server(s)).";
                if ($res['reload_note'] !== '') {
                    $msg .= ' ' . $res['reload_note'];
                }

                if (!empty($res['errors'])) {
                    return $this->redirectBack('velocity')
                        ->with('success', $msg)
                        ->with('error', 'Some servers skipped: ' . implode(' | ', array_slice($res['errors'], 0, 4)));
                }

                return $this->redirectBack('velocity')->with('success', $msg);
            } catch (Throwable $e) {
                return $this->redirectBack('velocity')->with('error', "Failed to sync '{$proxy->name}': " . $e->getMessage());
            }
        }

        $summary = $this->velocitySync->syncAllProxies(true);
        $msg = sprintf(
            'Velocity sync complete: %d proxy(s), %d updated, %d unchanged, %d reloaded, %d server(s) registered.',
            $summary['proxies'],
            $summary['synced'],
            $summary['unchanged'],
            $summary['reloaded'],
            $summary['servers_registered']
        );

        if (!empty($summary['errors'])) {
            return $this->redirectBack('velocity')
                ->with('success', $msg)
                ->with('error', implode(' | ', array_slice($summary['errors'], 0, 4)));
        }

        return $this->redirectBack('velocity')->with('success', $msg);
    }

    private function handleReloadVelocityNow(Request $request): RedirectResponse
    {
        $proxy = CloudflareSrvVelocityProxy::query()->find((int) $request->input('proxy_id'));
        if (!$proxy) {
            return $this->redirectBack('velocity')->with('error', 'Velocity proxy not found.');
        }

        try {
            $msg = $this->velocitySync->reloadProxy($proxy);

            return $this->redirectBack('velocity')->with('success', $msg);
        } catch (Throwable $e) {
            return $this->redirectBack('velocity')->with('error', "Reload failed for '{$proxy->name}': " . $e->getMessage());
        }
    }

    private function redirectBack(?string $tab = null): RedirectResponse
    {
        $params = $tab ? ['tab' => $tab] : [];

        return redirect()->route('admin.extensions.cloudflaresrv.index', $params);
    }
}
