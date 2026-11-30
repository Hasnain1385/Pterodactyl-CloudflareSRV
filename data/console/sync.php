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

foreach ($summary['errors'] as $error) {
    $this->warn(' - ' . $error);
}
