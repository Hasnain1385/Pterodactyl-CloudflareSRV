<?php

use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvSetting;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services\UpdateService;

/** @var \Illuminate\Console\Command $this */
$argv = $_SERVER['argv'] ?? [];
$isScheduledRun = in_array('schedule:run', $argv, true) || in_array('schedule:work', $argv, true);

$setting = CloudflareSrvSetting::current();
if ($isScheduledRun && !$setting->auto_update) {
    return;
}

/** @var UpdateService $updater */
$updater = app(UpdateService::class);

try {
    $result = $updater->applyUpdate(false);
    $this->info('[CloudflareSRV] ' . $result['message']);
} catch (Throwable $e) {
    $this->error('[CloudflareSRV] Update failed: ' . $e->getMessage());
}
