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
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\CloudflareApiClient;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\SrvSyncService;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Admin\BlueprintAdminLibrary as BlueprintExtensionLibrary;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Throwable;

class cloudflaresrvExtensionController extends Controller
{
    public function __construct(
        private ViewFactory $view,
        private BlueprintExtensionLibrary $blueprint,
        private CloudflareApiClient $cloudflare,
        private SrvSyncService $syncService,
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

        $records = $recordsQuery->orderByDesc('updated_at')->paginate(20)->withQueryString();

        $defaultEnabledMap = [];
        foreach ($nests as $nest) {
            foreach ($nest->eggs as $egg) {
                $egg->setRelation('nest', $nest);
                $defaultEnabledMap[$egg->id] = $this->syncService->isDefaultMinecraftEgg($egg);
            }
        }

        return $this->view->make('admin.extensions.cloudflaresrv.index', [
            'blueprint' => $this->blueprint,
            'setting' => $setting,
            'hasToken' => $setting->hasApiToken(),
            'nests' => $nests,
            'eggConfigs' => $eggConfigs,
            'defaultEnabledMap' => $defaultEnabledMap,
            'nodes' => $nodes,
            'nodeConfigs' => $nodeConfigs,
            'records' => $records,
            'search' => $search,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless((bool) $request->user()?->root_admin, 403);

        $action = (string) $request->input('_action', 'save_settings');

        return match ($action) {
            'test_connection' => $this->handleTestConnection(),
            'sync_now' => $this->handleSyncAll(false),
            'verify_sync' => $this->handleSyncAll(true),
            'resync_record' => $this->handleResyncRecord($request),
            'delete_record' => $this->handleDeleteRecord($request),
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
                    ]
                );
            }
        }

        // Save per-node target overrides.
        $nodeInputs = $request->input('nodes', []);
        if (is_array($nodeInputs)) {
            foreach ($nodeInputs as $nodeId => $cfg) {
                if (!is_numeric($nodeId) || !is_array($cfg)) {
                    continue;
                }

                $override = rtrim(strtolower(trim((string) ($cfg['target_override'] ?? ''))), '.');
                CloudflareSrvNodeConfig::query()->updateOrCreate(
                    ['node_id' => (int) $nodeId],
                    ['target_override' => $override !== '' ? substr($override, 0, 255) : null]
                );
            }
        }

        return $this->redirectBack()->with('success', 'Cloudflare SRV settings saved successfully.');
    }

    private function handleTestConnection(): RedirectResponse
    {
        $setting = CloudflareSrvSetting::current();
        $token = $setting->getApiToken();

        if (empty($token) || empty($setting->zone_id)) {
            return $this->redirectBack()->with('error', 'Save both a Cloudflare API Token and Zone ID before testing the connection.');
        }

        try {
            $zone = $this->cloudflare->verifyZone($token, (string) $setting->zone_id);

            return $this->redirectBack()->with(
                'success',
                sprintf('Connected to Cloudflare Zone "%s" (ID: %s, Status: %s).', $zone['name'], $zone['id'], $zone['status'])
            );
        } catch (Throwable $e) {
            return $this->redirectBack()->with('error', 'Cloudflare connection failed: ' . $e->getMessage());
        }
    }

    private function handleSyncAll(bool $verifyWithCloudflare): RedirectResponse
    {
        $setting = CloudflareSrvSetting::current();
        if (!$setting->isConfigured()) {
            return $this->redirectBack()->with('error', 'Enable the integration and configure API Token, Zone ID, and Base Domain first.');
        }

        $summary = $this->syncService->reconcileAll($verifyWithCloudflare);
        $message = sprintf(
            'Sync complete: %d created, %d updated, %d deleted, %d unchanged, %d skipped.',
            $summary['created'],
            $summary['updated'],
            $summary['deleted'],
            $summary['unchanged'],
            $summary['skipped']
        );

        if (!empty($summary['errors'])) {
            return $this->redirectBack()
                ->with('success', $message)
                ->with('error', 'Some servers failed to sync: ' . implode(' | ', array_slice($summary['errors'], 0, 5)));
        }

        return $this->redirectBack()->with('success', $message);
    }

    private function handleResyncRecord(Request $request): RedirectResponse
    {
        $serverId = (int) $request->input('server_id');
        $server = Server::query()->find($serverId);
        if (!$server) {
            try {
                $this->syncService->deleteForServerId($serverId);

                return $this->redirectBack()->with('success', "Removed orphan SRV record for deleted server #{$serverId}.");
            } catch (Throwable $e) {
                return $this->redirectBack()->with('error', "Failed to remove orphan SRV record for server #{$serverId}: " . $e->getMessage());
            }
        }

        try {
            $result = $this->syncService->syncServer($server, true);

            return $this->redirectBack()->with('success', "Server #{$serverId} sync result: {$result}.");
        } catch (Throwable $e) {
            return $this->redirectBack()->with('error', "Failed to sync server #{$serverId}: " . $e->getMessage());
        }
    }

    private function handleDeleteRecord(Request $request): RedirectResponse
    {
        $record = CloudflareSrvRecord::query()->find((int) $request->input('record_id'));
        if (!$record) {
            return $this->redirectBack()->with('error', 'SRV record not found.');
        }

        try {
            $this->syncService->deleteRecordModel($record);

            return $this->redirectBack()->with('success', "Deleted SRV record {$record->fqdn}.");
        } catch (Throwable $e) {
            return $this->redirectBack()->with('error', 'Failed to delete SRV record from Cloudflare: ' . $e->getMessage());
        }
    }

    private function redirectBack(): RedirectResponse
    {
        return redirect()->route('admin.extensions.cloudflaresrv.index');
    }
}
