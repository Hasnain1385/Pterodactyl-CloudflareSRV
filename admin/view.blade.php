<!-- CFSRV_VIEW_START -->
<style>
    .cfsrv-admin {
        --cf-bg: #0b1120;
        --cf-surface: #111827;
        --cf-surface-elevated: #172133;
        --cf-border: rgba(148, 163, 184, 0.16);
        --cf-border-strong: rgba(148, 163, 184, 0.28);
        --cf-text: #f1f5f9;
        --cf-muted: #94a3b8;
        --cf-accent: #f97316;
        --cf-accent-hover: #ea580c;
        --cf-blue: #38bdf8;
        --cf-green: #10b981;
        --cf-amber: #f59e0b;
        --cf-red: #ef4444;
        color: var(--cf-text);
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
        padding: 4px 0 24px;
    }

    .cfsrv-admin *,
    .cfsrv-admin *::before,
    .cfsrv-admin *::after {
        box-sizing: border-box;
    }

    /* Hide Blueprint's default extension header card if present above so our premium hero stands cleanly */
    .cfsrv-hero {
        background: linear-gradient(135deg, #0f172a 0%, #162238 55%, #1e1b2e 100%);
        border: 1px solid var(--cf-border-strong);
        border-radius: 14px;
        padding: 22px 24px;
        margin-bottom: 18px;
        box-shadow: 0 14px 35px rgba(2, 6, 23, 0.35);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
    }

    .cfsrv-hero-brand {
        display: flex;
        align-items: center;
        gap: 16px;
        min-width: 260px;
    }

    .cfsrv-hero-logo {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        background: linear-gradient(135deg, rgba(249, 115, 22, 0.2), rgba(56, 189, 248, 0.14));
        border: 1px solid rgba(249, 115, 22, 0.4);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .cfsrv-hero-title {
        margin: 0;
        font-size: 20px;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: #ffffff;
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .cfsrv-hero-sub {
        margin: 4px 0 0;
        font-size: 13px;
        color: var(--cf-muted);
    }

    .cfsrv-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.03em;
        text-transform: uppercase;
    }

    .cfsrv-pill--ok {
        background: rgba(16, 185, 129, 0.16);
        color: #34d399;
        border: 1px solid rgba(16, 185, 129, 0.35);
    }

    .cfsrv-pill--warn {
        background: rgba(245, 158, 11, 0.16);
        color: #fbbf24;
        border: 1px solid rgba(245, 158, 11, 0.35);
    }

    .cfsrv-pill--err {
        background: rgba(239, 68, 68, 0.16);
        color: #fca5a5;
        border: 1px solid rgba(239, 68, 68, 0.35);
    }

    .cfsrv-pill--muted {
        background: rgba(148, 163, 184, 0.14);
        color: #cbd5e1;
        border: 1px solid rgba(148, 163, 184, 0.25);
    }

    .cfsrv-pill--blue {
        background: rgba(56, 189, 248, 0.14);
        color: #7dd3fc;
        border: 1px solid rgba(56, 189, 248, 0.3);
    }

    .cfsrv-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: currentColor;
    }

    .cfsrv-hero-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
    }

    .cfsrv-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        height: 36px;
        padding: 0 14px;
        border-radius: 9px;
        font-size: 13px;
        font-weight: 600;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.15s ease;
        text-decoration: none;
        white-space: nowrap;
    }

    .cfsrv-btn--sm {
        height: 30px;
        padding: 0 10px;
        font-size: 12px;
        border-radius: 7px;
    }

    .cfsrv-btn--primary {
        background: linear-gradient(135deg, #f97316, #ea580c);
        color: #ffffff;
        box-shadow: 0 6px 18px rgba(234, 88, 12, 0.28);
    }

    .cfsrv-btn--primary:hover {
        filter: brightness(1.07);
        color: #ffffff;
    }

    .cfsrv-btn--secondary {
        background: rgba(30, 41, 59, 0.9);
        border-color: var(--cf-border-strong);
        color: var(--cf-text);
    }

    .cfsrv-btn--secondary:hover {
        background: rgba(51, 65, 85, 0.95);
        color: #ffffff;
    }

    .cfsrv-btn--info {
        background: rgba(56, 189, 248, 0.14);
        border-color: rgba(56, 189, 248, 0.35);
        color: #7dd3fc;
    }

    .cfsrv-btn--info:hover {
        background: rgba(56, 189, 248, 0.24);
        color: #e0f2fe;
    }

    .cfsrv-btn--warn {
        background: rgba(245, 158, 11, 0.15);
        border-color: rgba(245, 158, 11, 0.35);
        color: #fcd34d;
    }

    .cfsrv-btn--warn:hover {
        background: rgba(245, 158, 11, 0.25);
        color: #fef3c7;
    }

    .cfsrv-btn--danger {
        background: rgba(239, 68, 68, 0.14);
        border-color: rgba(239, 68, 68, 0.35);
        color: #fca5a5;
    }

    .cfsrv-btn--danger:hover {
        background: rgba(239, 68, 68, 0.25);
        color: #fee2e2;
    }

    .cfsrv-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    @media (max-width: 991px) {
        .cfsrv-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 560px) {
        .cfsrv-stats {
            grid-template-columns: 1fr;
        }
    }

    .cfsrv-stat-card {
        background: var(--cf-surface);
        border: 1px solid var(--cf-border);
        border-radius: 12px;
        padding: 15px 18px;
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .cfsrv-stat-label {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--cf-muted);
        font-weight: 600;
    }

    .cfsrv-stat-val {
        font-size: 22px;
        font-weight: 700;
        color: #ffffff;
        line-height: 1.2;
    }

    .cfsrv-stat-sub {
        font-size: 12px;
        color: var(--cf-muted);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .cfsrv-alert {
        border-radius: 10px;
        padding: 12px 16px;
        margin-bottom: 16px;
        font-size: 13px;
        display: flex;
        align-items: flex-start;
        gap: 10px;
        border: 1px solid transparent;
    }

    .cfsrv-alert--success {
        background: rgba(16, 185, 129, 0.14);
        border-color: rgba(16, 185, 129, 0.38);
        color: #a7f3d0;
    }

    .cfsrv-alert--error {
        background: rgba(239, 68, 68, 0.14);
        border-color: rgba(239, 68, 68, 0.38);
        color: #fecaca;
    }

    .cfsrv-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        padding: 6px;
        background: var(--cf-surface);
        border: 1px solid var(--cf-border);
        border-radius: 12px;
        margin-bottom: 18px;
    }

    .cfsrv-tab-btn {
        background: transparent;
        border: 1px solid transparent;
        color: var(--cf-muted);
        padding: 9px 16px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.15s ease;
    }

    .cfsrv-tab-btn:hover {
        color: #ffffff;
        background: rgba(148, 163, 184, 0.08);
    }

    .cfsrv-tab-btn.is-active {
        background: var(--cf-surface-elevated);
        color: #ffffff;
        border-color: var(--cf-border-strong);
        box-shadow: 0 2px 10px rgba(2, 6, 23, 0.3);
    }

    .cfsrv-tab-count {
        padding: 1px 7px;
        border-radius: 999px;
        font-size: 11px;
        background: rgba(148, 163, 184, 0.18);
        color: #e2e8f0;
    }

    .cfsrv-tab-count--err {
        background: rgba(239, 68, 68, 0.24);
        color: #fca5a5;
    }

    .cfsrv-panel {
        display: none;
    }

    .cfsrv-panel.is-active {
        display: block;
    }

    .cfsrv-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
    }

    .cfsrv-grid-nodes-eggs {
        display: grid;
        grid-template-columns: 6fr 6fr;
        gap: 18px;
    }

    @media (max-width: 1024px) {
        .cfsrv-grid-2,
        .cfsrv-grid-nodes-eggs {
            grid-template-columns: 1fr;
        }
    }

    .cfsrv-card {
        background: var(--cf-surface);
        border: 1px solid var(--cf-border);
        border-radius: 13px;
        overflow: hidden;
        box-shadow: 0 8px 24px rgba(2, 6, 23, 0.24);
    }

    .cfsrv-card-head {
        padding: 16px 20px;
        border-bottom: 1px solid var(--cf-border);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        background: rgba(255, 255, 255, 0.015);
    }

    .cfsrv-card-title {
        margin: 0;
        font-size: 15px;
        font-weight: 700;
        color: #ffffff;
    }

    .cfsrv-card-sub {
        margin: 2px 0 0;
        font-size: 12px;
        color: var(--cf-muted);
    }

    .cfsrv-card-body {
        padding: 20px;
    }

    .cfsrv-field {
        margin-bottom: 16px;
    }

    .cfsrv-field:last-child {
        margin-bottom: 0;
    }

    .cfsrv-label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: #cbd5e1;
        margin-bottom: 6px;
    }

    .cfsrv-input,
    .cfsrv-select,
    .cfsrv-textarea {
        width: 100%;
        background: var(--cf-bg);
        border: 1px solid var(--cf-border-strong);
        border-radius: 8px;
        color: #f8fafc;
        padding: 9px 12px;
        font-size: 13px;
        outline: none;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .cfsrv-input:focus,
    .cfsrv-select:focus,
    .cfsrv-textarea:focus {
        border-color: var(--cf-accent);
        box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.15);
    }

    .cfsrv-input--sm,
    .cfsrv-select--sm {
        padding: 6px 10px;
        font-size: 12px;
        border-radius: 6px;
    }

    .cfsrv-help {
        margin: 6px 0 0;
        font-size: 11.5px;
        color: var(--cf-muted);
        line-height: 1.45;
    }

    .cfsrv-help code {
        background: rgba(148, 163, 184, 0.14);
        color: #e2e8f0;
        padding: 1px 5px;
        border-radius: 4px;
        font-size: 11px;
    }

    .cfsrv-row-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .cfsrv-row-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    @media (max-width: 600px) {
        .cfsrv-row-2,
        .cfsrv-row-3 {
            grid-template-columns: 1fr;
        }
    }

    /* Toggle Switch */
    .cfsrv-switch-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 11px 14px;
        background: rgba(15, 23, 42, 0.65);
        border: 1px solid var(--cf-border);
        border-radius: 10px;
        margin-bottom: 10px;
        cursor: pointer;
    }

    .cfsrv-switch-row:hover {
        border-color: var(--cf-border-strong);
    }

    .cfsrv-switch-title {
        font-size: 13px;
        font-weight: 600;
        color: #f8fafc;
        display: block;
    }

    .cfsrv-switch-desc {
        font-size: 11.5px;
        color: var(--cf-muted);
        display: block;
        margin-top: 2px;
    }

    .cfsrv-switch {
        position: relative;
        width: 42px;
        height: 24px;
        flex-shrink: 0;
    }

    .cfsrv-switch input {
        opacity: 0;
        width: 0;
        height: 0;
        position: absolute;
    }

    .cfsrv-switch-slider {
        position: absolute;
        inset: 0;
        background: #334155;
        border-radius: 999px;
        transition: background 0.18s ease;
    }

    .cfsrv-switch-slider::before {
        content: "";
        position: absolute;
        width: 18px;
        height: 18px;
        left: 3px;
        top: 3px;
        border-radius: 50%;
        background: #ffffff;
        transition: transform 0.18s ease;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.4);
    }

    .cfsrv-switch input:checked + .cfsrv-switch-slider {
        background: var(--cf-accent);
    }

    .cfsrv-switch input:checked + .cfsrv-switch-slider::before {
        transform: translateX(18px);
    }

    .cfsrv-token-wrap {
        position: relative;
        display: flex;
        align-items: center;
    }

    .cfsrv-token-wrap .cfsrv-input {
        padding-right: 76px;
    }

    .cfsrv-token-toggle {
        position: absolute;
        right: 8px;
        background: rgba(148, 163, 184, 0.14);
        border: 1px solid var(--cf-border);
        color: #cbd5e1;
        border-radius: 6px;
        padding: 4px 9px;
        font-size: 11px;
        font-weight: 600;
        cursor: pointer;
    }

    .cfsrv-token-toggle:hover {
        color: #ffffff;
        background: rgba(148, 163, 184, 0.24);
    }

    .cfsrv-save-bar {
        margin-top: 18px;
        background: var(--cf-surface-elevated);
        border: 1px solid var(--cf-border-strong);
        border-radius: 12px;
        padding: 14px 20px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .cfsrv-table-wrap {
        overflow-x: auto;
    }

    .cfsrv-table-scroll {
        max-height: 460px;
        overflow-y: auto;
    }

    .cfsrv-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .cfsrv-table th {
        text-align: left;
        padding: 11px 16px;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--cf-muted);
        border-bottom: 1px solid var(--cf-border);
        background: rgba(15, 23, 42, 0.6);
        font-weight: 700;
        position: sticky;
        top: 0;
        z-index: 1;
    }

    .cfsrv-table td {
        padding: 12px 16px;
        border-bottom: 1px solid var(--cf-border);
        vertical-align: middle;
        color: var(--cf-text);
    }

    .cfsrv-table tbody tr:hover {
        background: rgba(148, 163, 184, 0.04);
    }

    .cfsrv-code {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 12px;
        background: rgba(15, 23, 42, 0.85);
        border: 1px solid var(--cf-border);
        color: #e2e8f0;
        padding: 3px 7px;
        border-radius: 6px;
        display: inline-block;
        word-break: break-all;
    }

    .cfsrv-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .cfsrv-filter-group {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
    }

    .cfsrv-filter-chip {
        padding: 5px 11px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 600;
        border: 1px solid var(--cf-border);
        color: var(--cf-muted);
        background: var(--cf-bg);
        text-decoration: none;
    }

    .cfsrv-filter-chip:hover {
        color: #ffffff;
        border-color: var(--cf-border-strong);
    }

    .cfsrv-filter-chip.is-active {
        background: rgba(249, 115, 22, 0.16);
        border-color: rgba(249, 115, 22, 0.45);
        color: #fdba74;
    }

    .cfsrv-search-form {
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .cfsrv-search-form .cfsrv-input {
        width: 230px;
        height: 32px;
        padding: 5px 10px;
    }

    .cfsrv-actions-cell {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        align-items: center;
    }
</style>

<div class="cfsrv-admin">
    {{-- Top Control Bar --}}
    <div class="cfsrv-hero">
        <div class="cfsrv-hero-brand">
            <div>
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    @if ($setting->isConfigured())
                        <span class="cfsrv-pill cfsrv-pill--ok"><span class="cfsrv-dot"></span> Active &amp; Ready</span>
                    @elseif ($setting->enabled)
                        <span class="cfsrv-pill cfsrv-pill--warn"><span class="cfsrv-dot"></span> Setup Incomplete</span>
                    @else
                        <span class="cfsrv-pill cfsrv-pill--muted"><span class="cfsrv-dot"></span> Disabled</span>
                    @endif
                    <span style="font-size: 13px; color: #cbd5e1; font-weight: 500;">
                        @if ($setting->isConfigured())
                            Syncing SRV records under <code>*.{{ $setting->base_domain }}</code>
                        @elseif ($setting->enabled)
                            Add your Cloudflare API Token, Zone ID, and Base Domain below
                        @else
                            Enable automatic SRV management in API &amp; DNS Configuration
                        @endif
                    </span>
                </div>
            </div>
        </div>

        <div class="cfsrv-hero-actions">
            <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                {!! csrf_field() !!}
                {!! method_field('PATCH') !!}
                <input type="hidden" name="_action" value="test_connection">
                <button type="submit" class="cfsrv-btn cfsrv-btn--info">
                    <i class="fa fa-plug"></i> Test Connection
                </button>
            </form>

            <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                {!! csrf_field() !!}
                {!! method_field('PATCH') !!}
                <input type="hidden" name="_action" value="sync_now">
                <button type="submit" class="cfsrv-btn cfsrv-btn--primary">
                    <i class="fa fa-refresh"></i> Sync Deployed Servers
                </button>
            </form>

            <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                {!! csrf_field() !!}
                {!! method_field('PATCH') !!}
                <input type="hidden" name="_action" value="verify_sync">
                <button type="submit" class="cfsrv-btn cfsrv-btn--warn">
                    <i class="fa fa-shield"></i> Verify &amp; Repair All
                </button>
            </form>
        </div>
    </div>

    {{-- Summary Metrics --}}
    <div class="cfsrv-stats">
        <div class="cfsrv-stat-card">
            <span class="cfsrv-stat-label">Wildcard Zone</span>
            <span class="cfsrv-stat-val" style="font-size: 16px; padding-top: 3px;">
                {{ $setting->base_domain ? '*.' . $setting->base_domain : 'Not Set' }}
            </span>
            <span class="cfsrv-stat-sub">
                Token: {{ $hasToken ? 'Encrypted & Stored' : 'Missing' }}
            </span>
        </div>
        <div class="cfsrv-stat-card">
            <span class="cfsrv-stat-label">Managed Records</span>
            <span class="cfsrv-stat-val">{{ $stats['total'] }}</span>
            <span class="cfsrv-stat-sub">{{ $stats['nodes'] }} panel node(s) configured</span>
        </div>
        <div class="cfsrv-stat-card">
            <span class="cfsrv-stat-label">Healthy Synced</span>
            <span class="cfsrv-stat-val" style="color: #34d399;">{{ $stats['synced'] }}</span>
            <span class="cfsrv-stat-sub">Verified with Cloudflare API</span>
        </div>
        <div class="cfsrv-stat-card">
            <span class="cfsrv-stat-label">Sync Conflicts / Errors</span>
            <span class="cfsrv-stat-val" style="color: {{ $stats['errors'] > 0 ? '#fca5a5' : '#cbd5e1' }};">
                {{ $stats['errors'] }}
            </span>
            <span class="cfsrv-stat-sub">
                {{ $stats['errors'] > 0 ? 'Use Adopt & Sync in Records tab' : 'All records clean' }}
            </span>
        </div>
    </div>

    {{-- Feedback Alerts --}}
    @if (session('success'))
        <div class="cfsrv-alert cfsrv-alert--success">
            <i class="fa fa-check-circle" style="margin-top: 2px;"></i>
            <div>{{ session('success') }}</div>
        </div>
    @endif

    @if (session('error'))
        <div class="cfsrv-alert cfsrv-alert--error">
            <i class="fa fa-exclamation-triangle" style="margin-top: 2px;"></i>
            <div>{{ session('error') }}</div>
        </div>
    @endif

    @if ($errors->any())
        <div class="cfsrv-alert cfsrv-alert--error">
            <i class="fa fa-exclamation-circle" style="margin-top: 2px;"></i>
            <div>
                <strong>Validation Error:</strong>
                <ul style="margin: 4px 0 0 18px; padding: 0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    {{-- Tab Bar --}}
    <div class="cfsrv-tabs" role="tablist">
        <button type="button" class="cfsrv-tab-btn {{ $activeTab === 'config' ? 'is-active' : '' }}" data-cfsrv-tab="config">
            <span>API &amp; DNS Configuration</span>
        </button>
        <button type="button" class="cfsrv-tab-btn {{ $activeTab === 'routing' ? 'is-active' : '' }}" data-cfsrv-tab="routing">
            <span>Nodes &amp; Eggs</span>
            <span class="cfsrv-tab-count">{{ $nodes->count() }}</span>
        </button>
        <button type="button" class="cfsrv-tab-btn {{ $activeTab === 'velocity' ? 'is-active' : '' }}" data-cfsrv-tab="velocity">
            <span>Velocity Proxy</span>
            <span class="cfsrv-tab-count">{{ $stats['velocity_proxies'] }}</span>
        </button>
        <button type="button" class="cfsrv-tab-btn {{ $activeTab === 'records' ? 'is-active' : '' }}" data-cfsrv-tab="records">
            <span>Managed SRV Records</span>
            <span class="cfsrv-tab-count">{{ $stats['total'] }}</span>
            @if ($stats['errors'] > 0)
                <span class="cfsrv-tab-count cfsrv-tab-count--err">{{ $stats['errors'] }} err</span>
            @endif
        </button>
        <button type="button" class="cfsrv-tab-btn {{ $activeTab === 'updates' ? 'is-active' : '' }}" data-cfsrv-tab="updates">
            <span>Updates</span>
            @if ($setting->last_known_version && version_compare($setting->last_known_version, $installedVersion, '>'))
                <span class="cfsrv-tab-count" style="background: rgba(249,115,22,0.25); color:#fdba74;">v{{ $setting->last_known_version }}</span>
            @endif
        </button>
    </div>

    {{-- Unified Settings Form covering Tab 1 (config) & Tab 2 (routing) --}}
    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" id="cfsrv-settings-form">
        {!! csrf_field() !!}
        {!! method_field('PATCH') !!}
        <input type="hidden" name="_action" value="save_settings">
        <input type="hidden" name="_tab" id="cfsrv-active-tab-input" value="{{ $activeTab === 'routing' ? 'routing' : 'config' }}">

        {{-- TAB 1: API & DNS Configuration --}}
        <div class="cfsrv-panel {{ $activeTab === 'config' ? 'is-active' : '' }}" data-cfsrv-panel="config">
            <div class="cfsrv-grid-2">
                {{-- Left Column: Credentials & SRV Defaults --}}
                <div class="cfsrv-card">
                    <div class="cfsrv-card-head">
                        <div>
                            <h3 class="cfsrv-card-title">Cloudflare API &amp; Zone</h3>
                            <p class="cfsrv-card-sub">Encrypted credentials and base domain for SRV records</p>
                        </div>
                    </div>
                    <div class="cfsrv-card-body">
                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Enable Automatic Cloudflare SRV</span>
                                <span class="cfsrv-switch-desc">Automatically create, update, and remove DNS SRV records</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="enabled" value="0">
                                <input type="checkbox" name="enabled" value="1" {{ old('enabled', $setting->enabled) ? 'checked' : '' }}>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <div class="cfsrv-field">
                            <label class="cfsrv-label" for="api_token">Cloudflare API Token</label>
                            <div class="cfsrv-token-wrap">
                                <input
                                    type="password"
                                    id="api_token"
                                    name="api_token"
                                    class="cfsrv-input"
                                    autocomplete="new-password"
                                    placeholder="{{ $hasToken ? '•••••••••••••••••••• (Leave blank to keep stored token)' : 'Paste Zone:DNS:Edit scoped Cloudflare API token' }}"
                                >
                                <button type="button" class="cfsrv-token-toggle" id="cfsrv-toggle-token">Show</button>
                            </div>
                            <p class="cfsrv-help">
                                Encrypted at rest with Laravel <code>APP_KEY</code>. Requires <strong>Zone &rarr; DNS &rarr; Edit</strong> permission.
                            </p>
                            @if ($hasToken)
                                <label style="display:inline-flex; align-items:center; gap:6px; margin-top:6px; font-size:12px; color:#fca5a5; cursor:pointer;">
                                    <input type="checkbox" name="clear_api_token" value="1"> Clear saved API token
                                </label>
                            @endif
                        </div>

                        <div class="cfsrv-row-2 cfsrv-field">
                            <div>
                                <label class="cfsrv-label" for="zone_id">Cloudflare Zone ID</label>
                                <input
                                    type="text"
                                    id="zone_id"
                                    name="zone_id"
                                    class="cfsrv-input"
                                    value="{{ old('zone_id', $setting->zone_id) }}"
                                    placeholder="023e105f4ecef8ad9ca31a8372d0c353"
                                >
                            </div>
                            <div>
                                <label class="cfsrv-label" for="base_domain">Base Domain</label>
                                <input
                                    type="text"
                                    id="base_domain"
                                    name="base_domain"
                                    class="cfsrv-input"
                                    value="{{ old('base_domain', $setting->base_domain) }}"
                                    placeholder="sastahost.qzz.io"
                                >
                            </div>
                        </div>

                        <p class="cfsrv-help" style="margin-bottom: 16px;">
                            Player join format: <code id="cfsrv-domain-preview">&lt;server-slug&gt;.{{ $setting->base_domain ?: 'yourdomain.com' }}</code>
                        </p>

                        <div class="cfsrv-row-2 cfsrv-field">
                            <div>
                                <label class="cfsrv-label" for="default_service">Default SRV Service</label>
                                <input
                                    type="text"
                                    id="default_service"
                                    name="default_service"
                                    class="cfsrv-input"
                                    value="{{ old('default_service', $setting->default_service) }}"
                                >
                            </div>
                            <div>
                                <label class="cfsrv-label" for="default_protocol">Default SRV Protocol</label>
                                <select id="default_protocol" name="default_protocol" class="cfsrv-select">
                                    <option value="_tcp" {{ old('default_protocol', $setting->default_protocol) === '_tcp' ? 'selected' : '' }}>_tcp</option>
                                    <option value="_udp" {{ old('default_protocol', $setting->default_protocol) === '_udp' ? 'selected' : '' }}>_udp</option>
                                </select>
                            </div>
                        </div>

                        <div class="cfsrv-row-3 cfsrv-field">
                            <div>
                                <label class="cfsrv-label" for="default_priority">Priority</label>
                                <input type="number" id="default_priority" name="default_priority" class="cfsrv-input" min="0" max="65535" value="{{ old('default_priority', $setting->default_priority) }}">
                            </div>
                            <div>
                                <label class="cfsrv-label" for="default_weight">Weight</label>
                                <input type="number" id="default_weight" name="default_weight" class="cfsrv-input" min="0" max="65535" value="{{ old('default_weight', $setting->default_weight) }}">
                            </div>
                            <div>
                                <label class="cfsrv-label" for="ttl">TTL (seconds)</label>
                                <input type="number" id="ttl" name="ttl" class="cfsrv-input" min="60" max="86400" value="{{ old('ttl', $setting->ttl) }}">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Right Column: Target Resolution & Policies --}}
                <div class="cfsrv-card">
                    <div class="cfsrv-card-head">
                        <div>
                            <h3 class="cfsrv-card-title">Target Resolution &amp; Policies</h3>
                            <p class="cfsrv-card-sub">Control target hostnames, conflict adoption, and subdomain rules</p>
                        </div>
                    </div>
                    <div class="cfsrv-card-body">
                        <div class="cfsrv-field">
                            <label class="cfsrv-label" for="target_mode">SRV Target Host Mode</label>
                            <select id="target_mode" name="target_mode" class="cfsrv-select">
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
                            <p class="cfsrv-help">
                                Per-node overrides always take priority. Raw IP addresses are skipped because DNS SRV targets require a hostname (with an unproxied A/AAAA record).
                            </p>
                        </div>

                        <div class="cfsrv-row-2 cfsrv-field">
                            <div>
                                <label class="cfsrv-label" for="global_target">Global Target Host</label>
                                <input
                                    type="text"
                                    id="global_target"
                                    name="global_target"
                                    class="cfsrv-input"
                                    value="{{ old('global_target', $setting->global_target) }}"
                                    placeholder="e.g. onboard.nexpk.com"
                                >
                            </div>
                            <div>
                                <label class="cfsrv-label" for="auto_mode">Auto-Provisioning Scope</label>
                                <select id="auto_mode" name="auto_mode" class="cfsrv-select">
                                    <option value="enabled_eggs" {{ old('auto_mode', $setting->auto_mode) === 'enabled_eggs' ? 'selected' : '' }}>
                                        Only Enabled Eggs
                                    </option>
                                    <option value="all_eggs" {{ old('auto_mode', $setting->auto_mode) === 'all_eggs' ? 'selected' : '' }}>
                                        All Deployed Servers
                                    </option>
                                </select>
                            </div>
                        </div>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Adopt &amp; Overwrite Unmanaged Records</span>
                                <span class="cfsrv-switch-desc">Take ownership of pre-existing Cloudflare SRV records matching a server slug</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="adopt_unmanaged" value="0">
                                <input type="checkbox" name="adopt_unmanaged" value="1" {{ old('adopt_unmanaged', $setting->adopt_unmanaged) ? 'checked' : '' }}>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Update Auto-Subdomain on Server Rename</span>
                                <span class="cfsrv-switch-desc">Keeps client-customized subdomains untouched</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="sync_on_rename" value="0">
                                <input type="checkbox" name="sync_on_rename" value="1" {{ old('sync_on_rename', $setting->sync_on_rename) ? 'checked' : '' }}>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Remove SRV While Suspended</span>
                                <span class="cfsrv-switch-desc">Always removes SRV records permanently on server deletion</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="remove_on_suspend" value="0">
                                <input type="checkbox" name="remove_on_suspend" value="1" {{ old('remove_on_suspend', $setting->remove_on_suspend) ? 'checked' : '' }}>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <div class="cfsrv-row-2 cfsrv-field">
                            <div>
                                <label class="cfsrv-label" for="min_subdomain_length">Min Subdomain Length</label>
                                <input type="number" id="min_subdomain_length" name="min_subdomain_length" class="cfsrv-input" min="1" max="32" value="{{ old('min_subdomain_length', $setting->min_subdomain_length) }}">
                            </div>
                            <div>
                                <label class="cfsrv-label" for="max_subdomain_length">Max Subdomain Length</label>
                                <input type="number" id="max_subdomain_length" name="max_subdomain_length" class="cfsrv-input" min="1" max="63" value="{{ old('max_subdomain_length', $setting->max_subdomain_length) }}">
                            </div>
                        </div>

                        <div class="cfsrv-field">
                            <label class="cfsrv-label" for="reserved_subdomains">Reserved Subdomains (comma-separated)</label>
                            <textarea id="reserved_subdomains" name="reserved_subdomains" class="cfsrv-textarea" rows="2">{{ old('reserved_subdomains', $setting->reserved_subdomains) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- TAB 2: Nodes & Eggs --}}
        <div class="cfsrv-panel {{ $activeTab === 'routing' ? 'is-active' : '' }}" data-cfsrv-panel="routing">
            <div class="cfsrv-grid-nodes-eggs">
                {{-- Per-Node Network & Target Overrides --}}
                <div class="cfsrv-card">
                    <div class="cfsrv-card-head">
                        <div>
                            <h3 class="cfsrv-card-title">Per-Node Network &amp; Target Mapping</h3>
                            <p class="cfsrv-card-sub">Set Public IP/Host for Cloudflare SRV and optional Local/GRE IP for Velocity backend connections</p>
                        </div>
                    </div>
                    <div class="cfsrv-table-wrap cfsrv-table-scroll">
                        <table class="cfsrv-table">
                            <thead>
                                <tr>
                                    <th>Node</th>
                                    <th>Public IP / Host (SRV)</th>
                                    <th>Local / GRE IP (Velocity)</th>
                                    <th>Target Override</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($nodes as $node)
                                    @php $nodeCfg = $nodeConfigs->get($node->id); @endphp
                                    <tr>
                                        <td>
                                            <strong>{{ $node->name }}</strong>
                                            <div style="margin-top:3px;"><span class="cfsrv-code">{{ $node->fqdn }}</span></div>
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                name="nodes[{{ $node->id }}][public_ip]"
                                                class="cfsrv-input cfsrv-input--sm"
                                                value="{{ old("nodes.{$node->id}.public_ip", $nodeCfg?->public_ip) }}"
                                                placeholder="e.g. 203.0.113.10"
                                            >
                                            @if ($nodeCfg?->public_dns_hostname)
                                                <div style="font-size:11px; color:#34d399; margin-top:3px;">
                                                    DNS A/AAAA: <code>{{ $nodeCfg->public_dns_hostname }}</code>
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                name="nodes[{{ $node->id }}][local_ip_override]"
                                                class="cfsrv-input cfsrv-input--sm"
                                                value="{{ old("nodes.{$node->id}.local_ip_override", $nodeCfg?->local_ip_override) }}"
                                                placeholder="Panel alloc IP (or 10.x)"
                                            >
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                name="nodes[{{ $node->id }}][target_override]"
                                                class="cfsrv-input cfsrv-input--sm"
                                                value="{{ old("nodes.{$node->id}.target_override", $nodeCfg?->target_override) }}"
                                                placeholder="Optional hostname"
                                            >
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" style="text-align:center; color:#94a3b8; padding:24px;">No nodes configured yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Per-Egg Configuration --}}
                <div class="cfsrv-card">
                    <div class="cfsrv-card-head">
                        <div>
                            <h3 class="cfsrv-card-title">Per-Egg SRV &amp; Velocity Rules</h3>
                            <p class="cfsrv-card-sub">Enable Cloudflare SRV, service/protocol, and Velocity auto-registration per egg</p>
                        </div>
                        <input
                            type="text"
                            id="cfsrv-egg-filter"
                            class="cfsrv-input cfsrv-input--sm"
                            style="width: 190px;"
                            placeholder="Filter eggs or nests..."
                        >
                    </div>
                    <div class="cfsrv-table-wrap cfsrv-table-scroll">
                        <table class="cfsrv-table">
                            <thead>
                                <tr>
                                    <th>Nest / Egg</th>
                                    <th style="width: 66px;">SRV</th>
                                    <th style="width: 72px;">Velocity</th>
                                    <th style="width: 130px;">Service</th>
                                    <th style="width: 92px;">Protocol</th>
                                </tr>
                            </thead>
                            <tbody id="cfsrv-egg-tbody">
                                @foreach ($nests as $nest)
                                    @foreach ($nest->eggs as $egg)
                                        @php
                                            $eggCfg = $eggConfigs->get($egg->id);
                                            $isEnabled = $eggCfg ? $eggCfg->enabled : ($defaultEnabledMap[$egg->id] ?? false);
                                            $isVelocityEnabled = $eggCfg ? (bool) $eggCfg->velocity_enabled : ($defaultVelocityEggMap[$egg->id] ?? false);
                                            $eggService = $eggCfg ? $eggCfg->service : $setting->default_service;
                                            $eggProto = $eggCfg ? $eggCfg->protocol : $setting->default_protocol;
                                        @endphp
                                        <tr data-egg-search="{{ strtolower($egg->name . ' ' . $nest->name) }}">
                                            <td>
                                                <strong>{{ $egg->name }}</strong>
                                                <div style="font-size:11.5px; color:#94a3b8;">{{ $nest->name }}</div>
                                            </td>
                                            <td>
                                                <label class="cfsrv-switch" style="margin:0;">
                                                    <input type="hidden" name="eggs[{{ $egg->id }}][enabled]" value="0">
                                                    <input type="checkbox" name="eggs[{{ $egg->id }}][enabled]" value="1" {{ $isEnabled ? 'checked' : '' }}>
                                                    <span class="cfsrv-switch-slider"></span>
                                                </label>
                                            </td>
                                            <td>
                                                <label class="cfsrv-switch" style="margin:0;">
                                                    <input type="hidden" name="eggs[{{ $egg->id }}][velocity_enabled]" value="0">
                                                    <input type="checkbox" name="eggs[{{ $egg->id }}][velocity_enabled]" value="1" {{ $isVelocityEnabled ? 'checked' : '' }}>
                                                    <span class="cfsrv-switch-slider"></span>
                                                </label>
                                            </td>
                                            <td>
                                                <input type="text" name="eggs[{{ $egg->id }}][service]" class="cfsrv-input cfsrv-input--sm" value="{{ $eggService }}">
                                            </td>
                                            <td>
                                                <select name="eggs[{{ $egg->id }}][protocol]" class="cfsrv-select cfsrv-select--sm">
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

        {{-- Save Bar (visible on Config & Routing tabs) --}}
        <div class="cfsrv-save-bar" id="cfsrv-save-bar" style="{{ in_array($activeTab, ['velocity', 'records', 'updates'], true) ? 'display:none;' : '' }}">
            <div style="font-size: 12.5px; color: #94a3b8;">
                Saves API settings, subdomain rules, node network overrides, and per-egg configurations together.
            </div>
            <button type="submit" class="cfsrv-btn cfsrv-btn--primary">
                <i class="fa fa-save"></i> Save All Settings
            </button>
        </div>
    </form>

    {{-- TAB 3: Velocity Proxy Integration (independent forms, never nested) --}}
    <div class="cfsrv-panel {{ $activeTab === 'velocity' ? 'is-active' : '' }}" data-cfsrv-panel="velocity">
        <div class="cfsrv-alert" style="background: rgba(56, 189, 248, 0.1); border-color: rgba(56, 189, 248, 0.3); color: #bae6fd;">
            <i class="fa fa-info-circle" style="margin-top: 2px;"></i>
            <div>
                <strong>Multi-Server Velocity Integration (Local &amp; GRE Edge Wings Nodes):</strong>
                Link your panel-hosted Velocity server below. Eligible client servers are automatically added to <code>[servers]</code> using their panel private IP &amp; port (or node Local/GRE IP override) and mapped in <code>[forced-hosts]</code> using their dynamic SRV join domain. Manual servers and <code>try = [...]</code> are preserved untouched.
                <span style="color:#fde68a;">Tip: On multi-client proxies, restrict <code>velocity.command.server</code> on Velocity so players cannot switch between other clients' servers via <code>/server</code>.</span>
            </div>
        </div>

        <div class="cfsrv-grid-2" style="margin-bottom: 18px;">
            {{-- Add / Update Velocity Proxy Form --}}
            <div class="cfsrv-card">
                <div class="cfsrv-card-head">
                    <div>
                        <h3 class="cfsrv-card-title">Link Velocity Proxy Server</h3>
                        <p class="cfsrv-card-sub">Select a Velocity server on any local or edge Wings node in this panel</p>
                    </div>
                </div>
                <div class="cfsrv-card-body">
                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                        {!! csrf_field() !!}
                        {!! method_field('PATCH') !!}
                        <input type="hidden" name="_action" value="save_velocity_proxy">

                        <div class="cfsrv-field">
                            <label class="cfsrv-label" for="velocity_server_id">Velocity Server (Panel / Edge Wings Node)</label>
                            <select id="velocity_server_id" name="server_id" class="cfsrv-select" required>
                                <option value="">-- Select Velocity Server --</option>
                                @foreach ($panelServers as $srv)
                                    @php
                                        $srvAddr = $srv->allocation ? ($srv->allocation->ip . ':' . $srv->allocation->port) : 'no allocation';
                                        $eggTag = $srv->egg?->name ? (' · ' . $srv->egg->name) : '';
                                    @endphp
                                    <option value="{{ $srv->id }}">
                                        #{{ $srv->id }} · {{ $srv->name }} ({{ $srv->node?->name ?? 'Unknown Node' }} · {{ $srvAddr }}{{ $eggTag }})
                                    </option>
                                @endforeach
                            </select>
                            <p class="cfsrv-help">If you select an already-linked server, saving updates its configuration.</p>
                        </div>

                        <div class="cfsrv-row-2 cfsrv-field">
                            <div>
                                <label class="cfsrv-label" for="velocity_name">Display Label (Optional)</label>
                                <input type="text" id="velocity_name" name="name" class="cfsrv-input" placeholder="e.g. Edge Velocity Proxy">
                            </div>
                            <div>
                                <label class="cfsrv-label" for="velocity_proxy_target">Velocity Proxy SRV Target (Optional)</label>
                                <input type="text" id="velocity_proxy_target" name="proxy_target" class="cfsrv-input" placeholder="e.g. node2.sastahost.qzz.io">
                                <p class="cfsrv-help">Used as the Cloudflare SRV target when routing client SRV records through this proxy (defaults to the proxy's Wings node target).</p>
                            </div>
                        </div>

                        <div class="cfsrv-row-2 cfsrv-field">
                            <div>
                                <label class="cfsrv-label" for="velocity_config_path">Config File Path</label>
                                <input type="text" id="velocity_config_path" name="config_path" class="cfsrv-input" value="velocity.toml">
                            </div>
                            <div>
                                <label class="cfsrv-label" for="velocity_reload_command">Reload Console Command</label>
                                <input type="text" id="velocity_reload_command" name="reload_command" class="cfsrv-input" value="velocity reload">
                            </div>
                        </div>

                        <div class="cfsrv-field">
                            <label class="cfsrv-label">Backend Node Scope (leave all unchecked to sync all nodes)</label>
                            <div style="display:flex; flex-wrap:wrap; gap:8px;">
                                @foreach ($nodes as $node)
                                    <label style="display:inline-flex; align-items:center; gap:6px; padding:5px 10px; background:var(--cf-bg); border:1px solid var(--cf-border); border-radius:7px; font-size:12px; color:#cbd5e1; cursor:pointer;">
                                        <input type="checkbox" name="node_ids[]" value="{{ $node->id }}">
                                        <span>{{ $node->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Enable Velocity Auto-Sync</span>
                                <span class="cfsrv-switch-desc">Automatically update <code>velocity.toml</code> when servers are created, changed, or deleted</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="enabled" value="0">
                                <input type="checkbox" name="enabled" value="1" checked>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Auto-Send Reload Command</span>
                                <span class="cfsrv-switch-desc">Runs <code>velocity reload</code> automatically when the proxy is online and config changed</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="auto_reload" value="0">
                                <input type="checkbox" name="auto_reload" value="1" checked>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Point Client SRV Records Through Proxy (Optional)</span>
                                <span class="cfsrv-switch-desc">Points client SRV records to this Velocity proxy's target address &amp; port (while Direct SRV uses each server's own hosting node)</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="route_dns_through_proxy" value="0">
                                <input type="checkbox" name="route_dns_through_proxy" value="1">
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Clean Default Placeholders (<code>lobby</code>, <code>factions</code>, <code>minigames</code>)</span>
                                <span class="cfsrv-switch-desc">Removes Velocity's example servers/forced-hosts and sets placeholder <code>try = []</code></span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="clean_placeholders" value="0">
                                <input type="checkbox" name="clean_placeholders" value="1" checked>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Forward Backend Status &amp; MOTD (<code>[ping-passthrough]</code>)</span>
                                <span class="cfsrv-switch-desc">Passes real server version, players, MOTD, and icon instead of Velocity's static MOTD</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="enable_ping_passthrough" value="0">
                                <input type="checkbox" name="enable_ping_passthrough" value="1" checked>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <div class="cfsrv-field" style="margin-top: 12px;">
                            <label class="cfsrv-label" for="velocity_forwarding_mode">Real Player IP Forwarding Mode</label>
                            <select id="velocity_forwarding_mode" name="forwarding_mode" class="cfsrv-select">
                                <option value="modern" selected>modern (Recommended — Paper/Purpur/Folia 1.13+ with forwarding.secret)</option>
                                <option value="legacy">legacy (BungeeCord mode — Spigot/older MC)</option>
                                <option value="bungeeguard">bungeeguard (BungeeGuard token)</option>
                                <option value="none">none (Disabled)</option>
                            </select>
                            <p class="cfsrv-help">Sets <code>player-info-forwarding-mode</code> in <code>velocity.toml</code> so backend servers see real player IPs and UUIDs.</p>
                        </div>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Auto-Configure Backend Servers for IP Forwarding</span>
                                <span class="cfsrv-switch-desc">Updates <code>server.properties</code> (<code>online-mode=false</code>) and <code>config/paper-global.yml</code> / <code>paper.yml</code> / <code>spigot.yml</code> via Wings</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="auto_configure_backends" value="0">
                                <input type="checkbox" name="auto_configure_backends" value="1" checked>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <button type="submit" class="cfsrv-btn cfsrv-btn--primary" style="margin-top: 6px;">
                            <i class="fa fa-plus-circle"></i> Save &amp; Sync Velocity Proxy
                        </button>
                    </form>
                </div>
            </div>

            {{-- Configured Proxies Table --}}
            <div class="cfsrv-card">
                <div class="cfsrv-card-head">
                    <div>
                        <h3 class="cfsrv-card-title">Configured Velocity Proxies ({{ $velocityProxies->count() }})</h3>
                        <p class="cfsrv-card-sub">Manage local and GRE-tunneled edge proxy servers</p>
                    </div>
                    @if ($velocityProxies->count() > 0)
                        <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                            {!! csrf_field() !!}
                            {!! method_field('PATCH') !!}
                            <input type="hidden" name="_action" value="sync_velocity_now">
                            <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--primary">
                                <i class="fa fa-refresh"></i> Sync All Proxies
                            </button>
                        </form>
                    @endif
                </div>
                <div class="cfsrv-table-wrap cfsrv-table-scroll">
                    <table class="cfsrv-table">
                        <thead>
                            <tr>
                                <th>Proxy Server</th>
                                <th>Status &amp; Entries</th>
                                <th style="width: 220px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($velocityProxies as $proxy)
                                <tr>
                                    <td>
                                        <strong>{{ $proxy->name }}</strong>
                                        <div style="font-size:11.5px; color:#94a3b8; margin-top:2px;">
                                            @if ($proxy->server)
                                                #{{ $proxy->server_id }} &middot; {{ $proxy->server->node?->name ?? 'Unknown Node' }}
                                                &middot; <code>{{ $proxy->config_path }}</code>
                                            @else
                                                <span style="color:#fca5a5;">Server missing</span>
                                            @endif
                                        </div>
                                        <div style="margin-top:4px; display:flex; gap:5px; flex-wrap:wrap;">
                                            <span class="cfsrv-pill {{ $proxy->auto_reload ? 'cfsrv-pill--blue' : 'cfsrv-pill--muted' }}">
                                                {{ $proxy->auto_reload ? 'Auto-Reload' : 'Manual Reload' }}
                                            </span>
                                            @if ($proxy->route_dns_through_proxy)
                                                <span class="cfsrv-pill cfsrv-pill--warn">
                                                    DNS &rarr; {{ $proxy->proxy_target ?: ($proxy->server?->node?->fqdn ?: 'Proxy') }}
                                                </span>
                                            @else
                                                <span class="cfsrv-pill cfsrv-pill--muted">Direct SRV</span>
                                            @endif
                                            @if ($proxy->clean_placeholders)
                                                <span class="cfsrv-pill cfsrv-pill--ok">Clean TOML</span>
                                            @endif
                                            @if ($proxy->enable_ping_passthrough)
                                                <span class="cfsrv-pill cfsrv-pill--blue">Ping Passthrough</span>
                                            @endif
                                            <span class="cfsrv-pill {{ ($proxy->forwarding_mode ?? 'modern') === 'none' ? 'cfsrv-pill--muted' : 'cfsrv-pill--ok' }}">
                                                IP Fwd: {{ strtoupper($proxy->forwarding_mode ?? 'modern') }}
                                            </span>
                                        </div>
                                        @if (($proxy->forwarding_mode ?? 'modern') === 'modern' && $proxy->getForwardingSecret())
                                            <div style="font-size:11px; color:#94a3b8; margin-top:4px;">
                                                Secret: <code style="user-select:all;">{{ $proxy->getForwardingSecret() }}</code>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @if (!$proxy->enabled)
                                            <span class="cfsrv-pill cfsrv-pill--muted">Disabled</span>
                                        @elseif ($proxy->last_error)
                                            <span class="cfsrv-pill cfsrv-pill--err" title="{{ $proxy->last_error }}">Error</span>
                                            <div style="font-size:11px; color:#fca5a5; margin-top:4px; max-width:210px;">
                                                {{ \Illuminate\Support\Str::limit($proxy->last_error, 80) }}
                                            </div>
                                        @elseif ($proxy->last_synced_at)
                                            <span class="cfsrv-pill cfsrv-pill--ok">{{ $proxy->entries_count }} servers</span>
                                            <div style="font-size:11px; color:#94a3b8; margin-top:4px;">
                                                Synced {{ $proxy->last_synced_at->diffForHumans() }}
                                            </div>
                                        @else
                                            <span class="cfsrv-pill cfsrv-pill--warn">Pending Sync</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="cfsrv-actions-cell">
                                            <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                                                {!! csrf_field() !!}
                                                {!! method_field('PATCH') !!}
                                                <input type="hidden" name="_action" value="sync_velocity_now">
                                                <input type="hidden" name="proxy_id" value="{{ $proxy->id }}">
                                                <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--info" title="Sync velocity.toml now">
                                                    <i class="fa fa-refresh"></i> Sync
                                                </button>
                                            </form>

                                            <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                                                {!! csrf_field() !!}
                                                {!! method_field('PATCH') !!}
                                                <input type="hidden" name="_action" value="reload_velocity_now">
                                                <input type="hidden" name="proxy_id" value="{{ $proxy->id }}">
                                                <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--warn" title="Send reload command">
                                                    <i class="fa fa-bolt"></i> Reload
                                                </button>
                                            </form>

                                            <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                                                {!! csrf_field() !!}
                                                {!! method_field('PATCH') !!}
                                                <input type="hidden" name="_action" value="toggle_velocity_proxy">
                                                <input type="hidden" name="proxy_id" value="{{ $proxy->id }}">
                                                <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--secondary">
                                                    {{ $proxy->enabled ? 'Pause' : 'Enable' }}
                                                </button>
                                            </form>

                                            <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;" onsubmit="return confirm('Remove this Velocity proxy from Cloudflare SRV sync?');">
                                                {!! csrf_field() !!}
                                                {!! method_field('PATCH') !!}
                                                <input type="hidden" name="_action" value="delete_velocity_proxy">
                                                <input type="hidden" name="proxy_id" value="{{ $proxy->id }}">
                                                <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--danger" title="Remove proxy">
                                                    <i class="fa fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" style="text-align:center; color:#94a3b8; padding:28px;">
                                        No Velocity proxies linked yet. Select your Velocity server on the left to begin.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Registered Velocity Routes Table --}}
        <div class="cfsrv-card">
            <div class="cfsrv-card-head">
                <div>
                    <h3 class="cfsrv-card-title">Auto-Added Velocity Server Routes ({{ $velocityEntries->count() }})</h3>
                    <p class="cfsrv-card-sub">Live <code>[servers]</code> and <code>[forced-hosts]</code> entries synced from Cloudflare SRV addresses and panel private IPs</p>
                </div>
            </div>
            <div class="cfsrv-table-wrap cfsrv-table-scroll">
                <table class="cfsrv-table">
                    <thead>
                        <tr>
                            <th>Proxy</th>
                            <th>Client Server</th>
                            <th>Velocity Key</th>
                            <th>Forced Host (SRV Address)</th>
                            <th>Private IP : Port</th>
                            <th>IP Forwarding</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($velocityEntries as $entry)
                            <tr>
                                <td>{{ $entry->proxy?->name ?? 'Proxy #' . $entry->proxy_id }}</td>
                                <td>
                                    @if ($entry->server)
                                        <a href="{{ route('admin.servers.view', $entry->server->id) }}" style="color:#7dd3fc; font-weight:600; text-decoration:none;">
                                            {{ $entry->server->name }}
                                        </a>
                                        <div style="font-size:11.5px; color:#94a3b8;">
                                            #{{ $entry->server_id }} &middot; {{ $entry->server->node?->name ?? 'Unknown Node' }}
                                        </div>
                                    @else
                                        <span class="cfsrv-pill cfsrv-pill--err">Deleted #{{ $entry->server_id }}</span>
                                    @endif
                                </td>
                                <td><span class="cfsrv-code">{{ $entry->velocity_key }}</span></td>
                                <td><span class="cfsrv-code">{{ $entry->forced_host }}</span></td>
                                <td><span class="cfsrv-code">{{ $entry->backend_address ?: '—' }}</span></td>
                                <td>
                                    @if ($entry->forwarding_status)
                                        <span style="font-size:11.5px; color:{{ $entry->forwarding_hash ? '#34d399' : '#fbbf24' }};">
                                            {{ $entry->forwarding_status }}
                                        </span>
                                    @else
                                        <span style="font-size:11.5px; color:#94a3b8;">Pending</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($entry->last_error)
                                        <span class="cfsrv-pill cfsrv-pill--err" title="{{ $entry->last_error }}">Error</span>
                                        <div style="font-size:11px; color:#fca5a5; margin-top:4px; max-width:220px;">
                                            {{ \Illuminate\Support\Str::limit($entry->last_error, 75) }}
                                        </div>
                                    @elseif ($entry->last_synced_at)
                                        <span class="cfsrv-pill cfsrv-pill--ok">Synced</span>
                                        <div style="font-size:11px; color:#94a3b8; margin-top:4px;">
                                            {{ $entry->last_synced_at->diffForHumans() }}
                                        </div>
                                    @else
                                        <span class="cfsrv-pill cfsrv-pill--warn">Pending</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align:center; color:#94a3b8; padding:26px;">
                                    No Velocity routes synced yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- TAB 3: Managed SRV Records (independent forms, never nested) --}}
    <div class="cfsrv-panel {{ $activeTab === 'records' ? 'is-active' : '' }}" data-cfsrv-panel="records">
        <div class="cfsrv-card">
            <div class="cfsrv-card-head">
                <div>
                    <h3 class="cfsrv-card-title">Managed SRV Records ({{ $records->total() }})</h3>
                    <p class="cfsrv-card-sub">Live DNS records synced with Cloudflare and assigned to servers</p>
                </div>

                <div class="cfsrv-toolbar">
                    <div class="cfsrv-filter-group">
                        <a href="{{ route('admin.extensions.cloudflaresrv.index', ['tab' => 'records', 'q' => $search]) }}"
                           class="cfsrv-filter-chip {{ $statusFilter === '' ? 'is-active' : '' }}">
                            All ({{ $stats['total'] }})
                        </a>
                        <a href="{{ route('admin.extensions.cloudflaresrv.index', ['tab' => 'records', 'status' => 'synced', 'q' => $search]) }}"
                           class="cfsrv-filter-chip {{ $statusFilter === 'synced' ? 'is-active' : '' }}">
                            Synced ({{ $stats['synced'] }})
                        </a>
                        <a href="{{ route('admin.extensions.cloudflaresrv.index', ['tab' => 'records', 'status' => 'errors', 'q' => $search]) }}"
                           class="cfsrv-filter-chip {{ $statusFilter === 'errors' ? 'is-active' : '' }}">
                            Errors ({{ $stats['errors'] }})
                        </a>
                    </div>

                    @if ($stats['errors'] > 0)
                        <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;" onsubmit="return confirm('Adopt and overwrite conflicting unmanaged Cloudflare SRV records for errored servers?');">
                            {!! csrf_field() !!}
                            {!! method_field('PATCH') !!}
                            <input type="hidden" name="_action" value="adopt_all">
                            <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--warn">
                                <i class="fa fa-wrench"></i> Adopt All Conflicts
                            </button>
                        </form>
                    @endif

                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="GET" class="cfsrv-search-form" style="margin:0;">
                        <input type="hidden" name="tab" value="records">
                        @if ($statusFilter !== '')
                            <input type="hidden" name="status" value="{{ $statusFilter }}">
                        @endif
                        <input type="text" name="q" class="cfsrv-input" placeholder="Search server or subdomain..." value="{{ $search }}">
                        <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--secondary">
                            <i class="fa fa-search"></i>
                        </button>
                    </form>
                </div>
            </div>

            <div class="cfsrv-table-wrap">
                <table class="cfsrv-table">
                    <thead>
                        <tr>
                            <th>Server</th>
                            <th>Join Address</th>
                            <th>Cloudflare SRV Name</th>
                            <th>Target &amp; Port</th>
                            <th>Status</th>
                            <th style="width: 210px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $record)
                            <tr>
                                <td>
                                    @if ($record->server)
                                        <a href="{{ route('admin.servers.view', $record->server->id) }}" style="color:#7dd3fc; font-weight:600; text-decoration:none;">
                                            {{ $record->server->name }}
                                        </a>
                                        <div style="font-size:11.5px; color:#94a3b8;">
                                            #{{ $record->server_id }} &middot; {{ $record->server->node?->name ?? 'Unknown Node' }}
                                        </div>
                                    @else
                                        <span class="cfsrv-pill cfsrv-pill--err">Deleted Server #{{ $record->server_id }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="cfsrv-code">{{ $record->join_address }}</span>
                                    <div style="margin-top: 4px;">
                                        @if ($record->is_custom)
                                            <span class="cfsrv-pill cfsrv-pill--blue">Custom</span>
                                        @else
                                            <span class="cfsrv-pill cfsrv-pill--muted">Auto</span>
                                        @endif
                                    </div>
                                </td>
                                <td><span class="cfsrv-code">{{ $record->fqdn }}</span></td>
                                <td>
                                    <span class="cfsrv-code">{{ $record->priority }} {{ $record->weight }} {{ $record->port }} {{ $record->target }}</span>
                                    @php $velEntries = $velocityEntriesByServer->get($record->server_id, collect()); @endphp
                                    @if ($velEntries->isNotEmpty())
                                        @php $firstVel = $velEntries->first(); @endphp
                                        <div style="margin-top: 4px; display:flex; gap:5px; align-items:center; flex-wrap:wrap;">
                                            <span class="cfsrv-pill {{ $firstVel->last_error ? 'cfsrv-pill--err' : 'cfsrv-pill--blue' }}">
                                                Velocity: {{ $firstVel->backend_address ?: 'Error' }}
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if ($record->last_error)
                                        <span class="cfsrv-pill cfsrv-pill--err" title="{{ $record->last_error }}">Error</span>
                                        <div style="font-size:11.5px; color:#fca5a5; margin-top:4px; max-width:260px;">
                                            {{ \Illuminate\Support\Str::limit($record->last_error, 85) }}
                                        </div>
                                    @elseif ($record->cf_record_id)
                                        <span class="cfsrv-pill cfsrv-pill--ok">Synced</span>
                                        <div style="font-size:11.5px; color:#94a3b8; margin-top:4px;">
                                            {{ $record->last_synced_at?->diffForHumans() }}
                                        </div>
                                    @else
                                        <span class="cfsrv-pill cfsrv-pill--warn">Pending</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="cfsrv-actions-cell">
                                        <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                                            {!! csrf_field() !!}
                                            {!! method_field('PATCH') !!}
                                            <input type="hidden" name="_action" value="resync_record">
                                            <input type="hidden" name="server_id" value="{{ $record->server_id }}">
                                            <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--info" title="Verify & Resync">
                                                <i class="fa fa-refresh"></i> Sync
                                            </button>
                                        </form>

                                        @if ($record->last_error)
                                            <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                                                {!! csrf_field() !!}
                                                {!! method_field('PATCH') !!}
                                                <input type="hidden" name="_action" value="adopt_record">
                                                <input type="hidden" name="server_id" value="{{ $record->server_id }}">
                                                <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--warn" title="Adopt & Overwrite Unmanaged Cloudflare Record">
                                                    <i class="fa fa-wrench"></i> Adopt
                                                </button>
                                            </form>
                                        @endif

                                        <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;" onsubmit="return confirm('Delete this Cloudflare SRV record?');">
                                            {!! csrf_field() !!}
                                            {!! method_field('PATCH') !!}
                                            <input type="hidden" name="_action" value="delete_record">
                                            <input type="hidden" name="record_id" value="{{ $record->id }}">
                                            <button type="submit" class="cfsrv-btn cfsrv-btn--sm cfsrv-btn--danger" title="Delete SRV Record">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align:center; color:#94a3b8; padding:28px;">
                                    No Cloudflare SRV records match your current filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($records->hasPages())
                <div style="padding: 14px 20px; border-top: 1px solid rgba(148, 163, 184, 0.16);">
                    {{ $records->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- TAB 4: GitHub In-Place Updates --}}
    <div class="cfsrv-panel {{ $activeTab === 'updates' ? 'is-active' : '' }}" data-cfsrv-panel="updates">
        @php
            $remoteVersion = $updateInfo['latest_version'] ?? $setting->last_known_version;
            $hasUpdate = $remoteVersion && version_compare($remoteVersion, $installedVersion, '>');
        @endphp
        <div class="cfsrv-grid-2">
            <div class="cfsrv-card">
                <div class="cfsrv-card-head">
                    <div>
                        <h3 class="cfsrv-card-title">In-Place GitHub Updater</h3>
                        <p class="cfsrv-card-sub">Check releases and pull updates directly from your public GitHub repository</p>
                    </div>
                    @if ($hasUpdate)
                        <span class="cfsrv-pill cfsrv-pill--warn">Update Available: v{{ $remoteVersion }}</span>
                    @elseif ($remoteVersion)
                        <span class="cfsrv-pill cfsrv-pill--ok">Up to Date</span>
                    @else
                        <span class="cfsrv-pill cfsrv-pill--muted">Not Checked Yet</span>
                    @endif
                </div>
                <div class="cfsrv-card-body">
                    <div class="cfsrv-row-2 cfsrv-field">
                        <div class="cfsrv-stat-card">
                            <span class="cfsrv-stat-label">Installed Version</span>
                            <span class="cfsrv-stat-val" style="font-size:18px;">v{{ $installedVersion }}</span>
                        </div>
                        <div class="cfsrv-stat-card">
                            <span class="cfsrv-stat-label">Latest GitHub Version</span>
                            <span class="cfsrv-stat-val" style="font-size:18px; color:{{ $hasUpdate ? '#fdba74' : '#34d399' }};">
                                {{ $remoteVersion ? 'v' . $remoteVersion : '—' }}
                            </span>
                        </div>
                    </div>

                    <p class="cfsrv-help" style="margin-bottom: 16px;">
                        Last checked:
                        <strong>{{ $setting->last_update_check_at ? $setting->last_update_check_at->diffForHumans() : 'Never' }}</strong>
                        &middot; CLI command: <code>php artisan cloudflaresrv:update</code>
                    </p>

                    @if (!empty($updateInfo['release_notes']))
                        <div class="cfsrv-field">
                            <label class="cfsrv-label">Release Notes</label>
                            <div style="background: var(--cf-bg); border: 1px solid var(--cf-border); border-radius: 8px; padding: 10px 12px; font-size: 12.5px; color: #cbd5e1; white-space: pre-wrap;">{{ $updateInfo['release_notes'] }}</div>
                        </div>
                    @endif

                    <div style="display:flex; flex-wrap:wrap; gap:10px; margin-top: 8px;">
                        <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                            {!! csrf_field() !!}
                            {!! method_field('PATCH') !!}
                            <input type="hidden" name="_action" value="check_updates">
                            <button type="submit" class="cfsrv-btn cfsrv-btn--info">
                                <i class="fa fa-search"></i> Check GitHub for Updates
                            </button>
                        </form>

                        <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;" onsubmit="return confirm('Download and apply the latest update from GitHub in-place?');">
                            {!! csrf_field() !!}
                            {!! method_field('PATCH') !!}
                            <input type="hidden" name="_action" value="apply_update">
                            <input type="hidden" name="force" value="{{ $hasUpdate ? '0' : '1' }}">
                            <button type="submit" class="cfsrv-btn cfsrv-btn--primary">
                                <i class="fa fa-cloud-download"></i> {{ $hasUpdate ? 'Install Update Now' : 'Force Re-sync from GitHub' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="cfsrv-card">
                <div class="cfsrv-card-head">
                    <div>
                        <h3 class="cfsrv-card-title">Update Source &amp; Schedule</h3>
                        <p class="cfsrv-card-sub">Configure public repository tracking and daily automatic updates</p>
                    </div>
                </div>
                <div class="cfsrv-card-body">
                    <form action="{{ route('admin.extensions.cloudflaresrv.index') }}" method="POST" style="margin:0;">
                        {!! csrf_field() !!}
                        {!! method_field('PATCH') !!}
                        <input type="hidden" name="_action" value="save_updater">

                        <div class="cfsrv-field">
                            <label class="cfsrv-label" for="github_repo">GitHub Public Repository (owner/repo)</label>
                            <input
                                type="text"
                                id="github_repo"
                                name="github_repo"
                                class="cfsrv-input"
                                value="{{ old('github_repo', $setting->github_repo ?: 'Hasnain1385/Pterodactyl-CloudflareSRV') }}"
                                placeholder="Hasnain1385/Pterodactyl-CloudflareSRV"
                            >
                            <p class="cfsrv-help">
                                Checks GitHub Releases first, then falls back to <code>main/conf.yml</code> and repository archive.
                            </p>
                        </div>

                        <label class="cfsrv-switch-row">
                            <span>
                                <span class="cfsrv-switch-title">Auto-Update Daily via Scheduler</span>
                                <span class="cfsrv-switch-desc">Automatically pulls &amp; installs new releases during daily Artisan schedule</span>
                            </span>
                            <span class="cfsrv-switch">
                                <input type="hidden" name="auto_update" value="0">
                                <input type="checkbox" name="auto_update" value="1" {{ old('auto_update', $setting->auto_update) ? 'checked' : '' }}>
                                <span class="cfsrv-switch-slider"></span>
                            </span>
                        </label>

                        <button type="submit" class="cfsrv-btn cfsrv-btn--secondary" style="margin-top: 6px;">
                            <i class="fa fa-save"></i> Save Update Preferences
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Clean Developer Attribution Footer --}}
    <div style="margin-top: 20px; padding: 12px 18px; border-radius: 10px; background: rgba(15, 23, 42, 0.45); border: 1px solid rgba(148, 163, 184, 0.14); display: flex; align-items: center; justify-content: flex-end; font-size: 12.5px; color: #94a3b8;">
        <div>
            Developed by
            <a href="https://github.com/Hasnain1385" target="_blank" rel="noopener noreferrer" style="color:#fdba74; font-weight:600; text-decoration:none;">
                Nain Digital Service
            </a>
        </div>
    </div>
</div>

<script>
    (function () {
        var tabButtons = document.querySelectorAll('[data-cfsrv-tab]');
        var panels = document.querySelectorAll('[data-cfsrv-panel]');
        var saveBar = document.getElementById('cfsrv-save-bar');
        var tabInput = document.getElementById('cfsrv-active-tab-input');

        function activateTab(tabName) {
            tabButtons.forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-cfsrv-tab') === tabName);
            });
            panels.forEach(function (panel) {
                panel.classList.toggle('is-active', panel.getAttribute('data-cfsrv-panel') === tabName);
            });
            if (saveBar) {
                saveBar.style.display = (tabName === 'velocity' || tabName === 'records' || tabName === 'updates') ? 'none' : 'flex';
            }
            if (tabInput && (tabName === 'config' || tabName === 'routing')) {
                tabInput.value = tabName;
            }
        }

        tabButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                activateTab(btn.getAttribute('data-cfsrv-tab'));
            });
        });

        var tokenInput = document.getElementById('api_token');
        var tokenToggle = document.getElementById('cfsrv-toggle-token');
        if (tokenInput && tokenToggle) {
            tokenToggle.addEventListener('click', function () {
                var isPwd = tokenInput.type === 'password';
                tokenInput.type = isPwd ? 'text' : 'password';
                tokenToggle.textContent = isPwd ? 'Hide' : 'Show';
            });
        }

        var domainInput = document.getElementById('base_domain');
        var domainPreview = document.getElementById('cfsrv-domain-preview');
        if (domainInput && domainPreview) {
            domainInput.addEventListener('input', function () {
                var val = domainInput.value.trim().replace(/\.+$/, '');
                domainPreview.textContent = '<server-slug>.' + (val || 'yourdomain.com');
            });
        }

        var eggFilter = document.getElementById('cfsrv-egg-filter');
        var eggRows = document.querySelectorAll('#cfsrv-egg-tbody tr[data-egg-search]');
        if (eggFilter && eggRows.length) {
            eggFilter.addEventListener('input', function () {
                var q = eggFilter.value.trim().toLowerCase();
                eggRows.forEach(function (row) {
                    var hay = row.getAttribute('data-egg-search') || '';
                    row.style.display = q === '' || hay.indexOf(q) !== -1 ? '' : 'none';
                });
            });
        }
    })();
</script>
<!-- CFSRV_VIEW_END -->
