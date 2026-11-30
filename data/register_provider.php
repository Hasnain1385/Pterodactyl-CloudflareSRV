<?php

declare(strict_types=1);

$action = $argv[1] ?? '';
$panelDir = rtrim($argv[2] ?? getcwd(), '/');
$configFile = $panelDir . '/config/app.php';
$providerLine = '        Pterodactyl\\BlueprintFramework\\Extensions\\cloudflaresrv\\CloudflareSrvServiceProvider::class,';
$providerNeedle = 'Pterodactyl\\BlueprintFramework\\Extensions\\cloudflaresrv\\CloudflareSrvServiceProvider::class';

if (!is_file($configFile)) {
    fwrite(STDERR, "[CloudflareSRV] config/app.php not found at {$configFile}\n");
    exit(0);
}

$content = file_get_contents($configFile);
if ($content === false) {
    fwrite(STDERR, "[CloudflareSRV] Unable to read {$configFile}\n");
    exit(1);
}

$updated = $content;

if ($action === 'install') {
    if (str_contains($content, $providerNeedle)) {
        echo "[CloudflareSRV] ServiceProvider already registered in config/app.php\n";
        exit(0);
    }

    $anchors = [
        'Pterodactyl\\Providers\\RouteServiceProvider::class,',
        'Pterodactyl\\Providers\\RepositoryServiceProvider::class,',
        'App\\Providers\\RouteServiceProvider::class,',
    ];

    $inserted = false;
    foreach ($anchors as $anchor) {
        if (str_contains($content, $anchor)) {
            $updated = str_replace($anchor, $anchor . "\n" . $providerLine, $content);
            $inserted = true;
            break;
        }
    }

    if (!$inserted) {
        fwrite(STDERR, "[CloudflareSRV] Could not find a provider anchor in config/app.php; please register CloudflareSrvServiceProvider manually.\n");
        exit(0);
    }
} elseif ($action === 'remove') {
    if (!str_contains($content, $providerNeedle)) {
        echo "[CloudflareSRV] ServiceProvider not present in config/app.php\n";
        exit(0);
    }

    $lines = preg_split("/\r\n|\n|\r/", $content);
    $filtered = array_filter($lines, static fn (string $line): bool => !str_contains($line, $providerNeedle));
    $updated = implode("\n", $filtered) . "\n";
} else {
    fwrite(STDERR, "Usage: php register_provider.php [install|remove] [panel_dir]\n");
    exit(1);
}

$tmpFile = $configFile . '.cfsrv.tmp';
if (file_put_contents($tmpFile, $updated) === false) {
    fwrite(STDERR, "[CloudflareSRV] Failed to write temporary config file.\n");
    exit(1);
}

$output = [];
$exitCode = 0;
exec('php -l ' . escapeshellarg($tmpFile) . ' 2>&1', $output, $exitCode);
if ($exitCode !== 0) {
    @unlink($tmpFile);
    fwrite(STDERR, "[CloudflareSRV] PHP syntax check failed; aborting config/app.php edit:\n" . implode("\n", $output) . "\n");
    exit(1);
}

if (!rename($tmpFile, $configFile)) {
    @unlink($tmpFile);
    fwrite(STDERR, "[CloudflareSRV] Failed to replace config/app.php\n");
    exit(1);
}

echo "[CloudflareSRV] Successfully updated config/app.php ({$action}).\n";
