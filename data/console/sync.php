<?php

use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\SrvSyncService;

/** @var \Illuminate\Console\Command $this */
$service = app(SrvSyncService::class);
$summary = $service->reconcileAll(false);

$this->info(sprintf(
    '[CloudflareSRV] Sync complete: created=%d, updated=%d, deleted=%d, unchanged=%d, skipped=%d, errors=%d',
    $summary['created'],
    $summary['updated'],
    $summary['deleted'],
    $summary['unchanged'],
    $summary['skipped'],
    count($summary['errors'])
));

if (!empty($summary['velocity']) && ($summary['velocity']['proxies'] ?? 0) > 0) {
    $v = $summary['velocity'];
    $this->info(sprintf(
        '[CloudflareSRV] Velocity sync: proxies=%d, updated=%d, unchanged=%d, reloaded=%d, servers=%d',
        $v['proxies'] ?? 0,
        $v['synced'] ?? 0,
        $v['unchanged'] ?? 0,
        $v['reloaded'] ?? 0,
        $v['servers_registered'] ?? 0
    ));
}

foreach ($summary['errors'] as $error) {
    $this->warn(' - ' . $error);
}
