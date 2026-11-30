@extends('layouts.admin')

@section('title')
    Cloudflare SRV
@endsection

@section('content-header')
    <h1>Cloudflare SRV <small>Automatic SRV records &amp; custom join addresses</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li><a href="{{ route('admin.extensions') }}">Extensions</a></li>
        <li class="active">Cloudflare SRV</li>
    </ol>
@endsection

@section('content')
@if (session('success'))
    <div class="alert alert-success">
        <i class="fa fa-check-circle"></i> {{ session('success') }}
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger">
        <i class="fa fa-exclamation-triangle"></i> {{ session('error') }}
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger">
        <strong>Validation Error:</strong>
        <ul style="margin-bottom: 0;">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row" style="margin-bottom: 15px;">
    <div class="col-xs-12">
        <div class="box box-default">
            <div class="box-body" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between;">
                <div>
                    <strong>Status:</strong>
                    @if ($setting->isConfigured())
                        <span class="label label-success">Configured &amp; Active</span>
                    @elseif ($setting->enabled)
                        <span class="label label-warning">Enabled (Missing Credentials / Domain)</span>
                    @else
                        <span class="label label-default">Disabled</span>
                    @endif
                    <span class="text-muted" style="margin-left: 10px;">
                        API Token: <strong>{{ $hasToken ? 'Saved (Encrypted)' : 'Not Set' }}</strong>
                        @if ($setting->base_domain)
                            &middot; Domain: <code>*.{{ $setting->base_domain }}</code>
                        @endif
                    </span>
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="display:inline;">
                        {!! csrf_field() !!}
                        {!! method_field('PATCH') !!}
                        <input type="hidden" name="_action" value="test_connection">
                        <button type="submit" class="btn btn-sm btn-info">
                            <i class="fa fa-plug"></i> Test Cloudflare Connection
                        </button>
                    </form>

                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="display:inline;">
                        {!! csrf_field() !!}
                        {!! method_field('PATCH') !!}
                        <input type="hidden" name="_action" value="sync_now">
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="fa fa-refresh"></i> Sync Deployed Servers
                        </button>
                    </form>

                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="display:inline;">
                        {!! csrf_field() !!}
                        {!! method_field('PATCH') !!}
                        <input type="hidden" name="_action" value="verify_sync">
                        <button type="submit" class="btn btn-sm btn-warning">
                            <i class="fa fa-shield"></i> Verify &amp; Repair All with Cloudflare
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST">
    {!! csrf_field() !!}
    {!! method_field('PATCH') !!}
    <input type="hidden" name="_action" value="save_settings">

    <div class="row">
        <div class="col-md-6">
            <div class="box box-primary">
                <div class="box-header with-border">
                    <h3 class="box-title">Cloudflare API &amp; Zone Settings</h3>
                </div>
                <div class="box-body">
                    <div class="form-group">
                        <label>
                            <input type="hidden" name="enabled" value="0">
                            <input type="checkbox" name="enabled" value="1" {{ old('enabled', $setting->enabled) ? 'checked' : '' }}>
                            Enable Automatic Cloudflare SRV Management
                        </label>
                    </div>

                    <div class="form-group">
                        <label for="api_token">Cloudflare API Token</label>
                        <input
                            type="password"
                            id="api_token"
                            name="api_token"
                            class="form-control"
                            autocomplete="new-password"
                            placeholder="{{ $hasToken ? '•••••••••••••••• (Leave blank to keep existing encrypted token)' : 'Paste Zone:DNS:Edit scoped Cloudflare API Token' }}"
                        >
                        <p class="help-block">
                            Stored encrypted on the server using Laravel's <code>APP_KEY</code> and never exposed to clients. Needs <strong>Zone &rarr; DNS &rarr; Edit</strong> permission for this Zone ID.
                        </p>
                        @if ($hasToken)
                            <label class="text-danger" style="font-weight: normal;">
                                <input type="checkbox" name="clear_api_token" value="1"> Clear saved API token
                            </label>
                        @endif
                    </div>

                    <div class="form-group">
                        <label for="zone_id">Cloudflare Zone ID</label>
                        <input
                            type="text"
                            id="zone_id"
                            name="zone_id"
                            class="form-control"
                            value="{{ old('zone_id', $setting->zone_id) }}"
                            placeholder="e.g. 023e105f4ecef8ad9ca31a8372d0c353"
                        >
                    </div>

                    <div class="form-group">
                        <label for="base_domain">Base Domain</label>
                        <input
                            type="text"
                            id="base_domain"
                            name="base_domain"
                            class="form-control"
                            value="{{ old('base_domain', $setting->base_domain) }}"
                            placeholder="e.g. sastahost.qzz.io"
                        >
                        <p class="help-block">
                            Players will join using <code>&lt;server-slug&gt;.{{ $setting->base_domain ?: 'yourdomain.com' }}</code>.
                        </p>
                    </div>

                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label for="default_service">Default SRV Service</label>
                                <input
                                    type="text"
                                    id="default_service"
                                    name="default_service"
                                    class="form-control"
                                    value="{{ old('default_service', $setting->default_service) }}"
                                >
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label for="default_protocol">Default SRV Protocol</label>
                                <select id="default_protocol" name="default_protocol" class="form-control">
                                    <option value="_tcp" {{ old('default_protocol', $setting->default_protocol) === '_tcp' ? 'selected' : '' }}>_tcp</option>
                                    <option value="_udp" {{ old('default_protocol', $setting->default_protocol) === '_udp' ? 'selected' : '' }}>_udp</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label for="default_priority">Priority</label>
                                <input type="number" id="default_priority" name="default_priority" class="form-control" min="0" max="65535" value="{{ old('default_priority', $setting->default_priority) }}">
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label for="default_weight">Weight</label>
                                <input type="number" id="default_weight" name="default_weight" class="form-control" min="0" max="65535" value="{{ old('default_weight', $setting->default_weight) }}">
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label for="ttl">TTL (seconds)</label>
                                <input type="number" id="ttl" name="ttl" class="form-control" min="60" max="86400" value="{{ old('ttl', $setting->ttl) }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="box box-primary">
                <div class="box-header with-border">
                    <h3 class="box-title">Target Resolution &amp; Subdomain Rules</h3>
                </div>
                <div class="box-body">
                    <div class="form-group">
                        <label for="target_mode">SRV Target Host Mode</label>
                        <select id="target_mode" name="target_mode" class="form-control">
                            <option value="allocation_alias_then_node" {{ old('target_mode', $setting->target_mode) === 'allocation_alias_then_node' ? 'selected' : '' }}>
                                Allocation IP Alias, fallback to Node FQDN (Recommended)
                            </option>
                            <option value="node_fqdn" {{ old('target_mode', $setting->target_mode) === 'node_fqdn' ? 'selected' : '' }}>
                                Node FQDN only
                            </option>
                            <option value="global_custom" {{ old('target_mode', $setting->target_mode) === 'global_custom' ? 'selected' : '' }}>
                                Global Custom Target Host
                            </option>
                        </select>
                        <p class="help-block">
                            Per-node overrides below always take priority if set. Raw IP addresses are skipped automatically since DNS SRV targets require a hostname (e.g. <code>onboard.nexpk.com</code>).
                        </p>
                    </div>

                    <div class="form-group">
                        <label for="global_target">Global Target Host (Fallback / Override)</label>
                        <input
                            type="text"
                            id="global_target"
                            name="global_target"
                            class="form-control"
                            value="{{ old('global_target', $setting->global_target) }}"
                            placeholder="e.g. onboard.nexpk.com"
                        >
                    </div>

                    <div class="form-group">
                        <label for="auto_mode">Server Auto-Provisioning Mode</label>
                        <select id="auto_mode" name="auto_mode" class="form-control">
                            <option value="enabled_eggs" {{ old('auto_mode', $setting->auto_mode) === 'enabled_eggs' ? 'selected' : '' }}>
                                Only Enabled Eggs (Minecraft eggs enabled by default)
                            </option>
                            <option value="all_eggs" {{ old('auto_mode', $setting->auto_mode) === 'all_eggs' ? 'selected' : '' }}>
                                All Deployed Servers
                            </option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label style="display:block;">
                            <input type="hidden" name="sync_on_rename" value="0">
                            <input type="checkbox" name="sync_on_rename" value="1" {{ old('sync_on_rename', $setting->sync_on_rename) ? 'checked' : '' }}>
                            Update auto-generated subdomain when a server is renamed (keeps client-customized URLs unchanged)
                        </label>
                        <label style="display:block;">
                            <input type="hidden" name="remove_on_suspend" value="0">
                            <input type="checkbox" name="remove_on_suspend" value="1" {{ old('remove_on_suspend', $setting->remove_on_suspend) ? 'checked' : '' }}>
                            Remove SRV record while a server is suspended (always removed on delete/termination)
                        </label>
                    </div>

                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label for="min_subdomain_length">Min Subdomain Length</label>
                                <input type="number" id="min_subdomain_length" name="min_subdomain_length" class="form-control" min="1" max="32" value="{{ old('min_subdomain_length', $setting->min_subdomain_length) }}">
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label for="max_subdomain_length">Max Subdomain Length</label>
                                <input type="number" id="max_subdomain_length" name="max_subdomain_length" class="form-control" min="1" max="63" value="{{ old('max_subdomain_length', $setting->max_subdomain_length) }}">
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="reserved_subdomains">Reserved Subdomains (comma-separated)</label>
                        <textarea id="reserved_subdomains" name="reserved_subdomains" class="form-control" rows="2">{{ old('reserved_subdomains', $setting->reserved_subdomains) }}</textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-5">
            <div class="box box-info">
                <div class="box-header with-border">
                    <h3 class="box-title">Per-Node Target Overrides</h3>
                </div>
                <div class="box-body table-responsive no-padding">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Node</th>
                                <th>Node FQDN</th>
                                <th>Target Override (Optional)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($nodes as $node)
                                @php $nodeCfg = $nodeConfigs->get($node->id); @endphp
                                <tr>
                                    <td>{{ $node->name }}</td>
                                    <td><code>{{ $node->fqdn }}</code></td>
                                    <td>
                                        <input
                                            type="text"
                                            name="nodes[{{ $node->id }}][target_override]"
                                            class="form-control input-sm"
                                            value="{{ old("nodes.{$node->id}.target_override", $nodeCfg?->target_override) }}"
                                            placeholder="e.g. onboard.nexpk.com"
                                        >
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-muted text-center">No nodes configured yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-md-7">
            <div class="box box-info">
                <div class="box-header with-border">
                    <h3 class="box-title">Per-Egg SRV Configuration</h3>
                </div>
                <div class="box-body table-responsive no-padding" style="max-height: 420px; overflow-y: auto;">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Nest / Egg</th>
                                <th style="width: 80px;">Enabled</th>
                                <th style="width: 150px;">Service</th>
                                <th style="width: 110px;">Protocol</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($nests as $nest)
                                @foreach ($nest->eggs as $egg)
                                    @php
                                        $eggCfg = $eggConfigs->get($egg->id);
                                        $isEnabled = $eggCfg ? $eggCfg->enabled : ($defaultEnabledMap[$egg->id] ?? false);
                                        $eggService = $eggCfg ? $eggCfg->service : $setting->default_service;
                                        $eggProto = $eggCfg ? $eggCfg->protocol : $setting->default_protocol;
                                    @endphp
                                    <tr>
                                        <td>
                                            <strong>{{ $egg->name }}</strong>
                                            <br><small class="text-muted">{{ $nest->name }}</small>
                                        </td>
                                        <td>
                                            <input type="hidden" name="eggs[{{ $egg->id }}][enabled]" value="0">
                                            <input type="checkbox" name="eggs[{{ $egg->id }}][enabled]" value="1" {{ $isEnabled ? 'checked' : '' }}>
                                        </td>
                                        <td>
                                            <input type="text" name="eggs[{{ $egg->id }}][service]" class="form-control input-sm" value="{{ $eggService }}">
                                        </td>
                                        <td>
                                            <select name="eggs[{{ $egg->id }}][protocol]" class="form-control input-sm">
                                                <option value="_tcp" {{ $eggProto === '_tcp' ? 'selected' : '' }}>_tcp</option>
                                                <option value="_udp" {{ $eggProto === '_udp' ? 'selected' : '' }}>_udp</option>
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row" style="margin-bottom: 20px;">
        <div class="col-xs-12">
            <button type="submit" class="btn btn-success btn-lg">
                <i class="fa fa-save"></i> Save All Cloudflare SRV Settings
            </button>
        </div>
    </div>
</form>

<div class="row">
    <div class="col-xs-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">Managed SRV Records ({{ $records->total() }})</h3>
                <div class="box-tools">
                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="GET" class="input-group input-group-sm" style="width: 260px;">
                        <input type="text" name="q" class="form-control pull-right" placeholder="Search server or subdomain..." value="{{ $search }}">
                        <div class="input-group-btn">
                            <button type="submit" class="btn btn-default"><i class="fa fa-search"></i></button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="box-body table-responsive no-padding">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Server</th>
                            <th>Join Address</th>
                            <th>Cloudflare SRV Name</th>
                            <th>Target &amp; Port</th>
                            <th>Status</th>
                            <th style="width: 160px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $record)
                            <tr>
                                <td>
                                    @if ($record->server)
                                        <a href="{{ route('admin.servers.view', $record->server->id) }}">
                                            <strong>{{ $record->server->name }}</strong>
                                        </a>
                                        <br><small class="text-muted">#{{ $record->server_id }} &middot; {{ $record->server->node?->name }}</small>
                                    @else
                                        <span class="label label-danger">Deleted Server #{{ $record->server_id }}</span>
                                    @endif
                                </td>
                                <td>
                                    <code>{{ $record->join_address }}</code>
                                    @if ($record->is_custom)
                                        <span class="label label-info">Custom</span>
                                    @else
                                        <span class="label label-default">Auto</span>
                                    @endif
                                </td>
                                <td><code>{{ $record->fqdn }}</code></td>
                                <td>
                                    <code>{{ $record->priority }} {{ $record->weight }} {{ $record->port }} {{ $record->target }}</code>
                                </td>
                                <td>
                                    @if ($record->last_error)
                                        <span class="label label-danger" title="{{ $record->last_error }}">Error</span>
                                        <br><small class="text-danger">{{ \Illuminate\Support\Str::limit($record->last_error, 60) }}</small>
                                    @elseif ($record->cf_record_id)
                                        <span class="label label-success">Synced</span>
                                        <br><small class="text-muted">{{ $record->last_synced_at?->diffForHumans() }}</small>
                                    @else
                                        <span class="label label-warning">Pending</span>
                                    @endif
                                </td>
                                <td>
                                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="display:inline;">
                                        {!! csrf_field() !!}
                                        {!! method_field('PATCH') !!}
                                        <input type="hidden" name="_action" value="resync_record">
                                        <input type="hidden" name="server_id" value="{{ $record->server_id }}">
                                        <button type="submit" class="btn btn-xs btn-primary" title="Verify & Resync">
                                            <i class="fa fa-refresh"></i>
                                        </button>
                                    </form>

                                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="display:inline;" onsubmit="return confirm('Delete this Cloudflare SRV record?');">
                                        {!! csrf_field() !!}
                                        {!! method_field('PATCH') !!}
                                        <input type="hidden" name="_action" value="delete_record">
                                        <input type="hidden" name="record_id" value="{{ $record->id }}">
                                        <button type="submit" class="btn btn-xs btn-danger" title="Delete SRV Record">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted" style="padding: 20px;">
                                    No Cloudflare SRV records have been provisioned yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($records->hasPages())
                <div class="box-footer clearfix">
                    {{ $records->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
