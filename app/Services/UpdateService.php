<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvSetting;
use RuntimeException;
use Throwable;
use ZipArchive;

class UpdateService
{
    public const DEFAULT_REPO = 'Hasnain1385/Pterodactyl-CloudflareSRV';
    public const CURRENT_VERSION = '1.1.4';

    public function getInstalledVersion(): string
    {
        $candidates = [
            base_path('.blueprint/extensions/cloudflaresrv/private/conf.yml'),
            base_path('.blueprint/dev/cloudflaresrv/conf.yml'),
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                $version = $this->parseVersionFromConf((string) file_get_contents($path));
                if ($version !== null) {
                    return $version;
                }
            }
        }

        return self::CURRENT_VERSION;
    }

    public function normalizeRepo(?string $raw): string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return self::DEFAULT_REPO;
        }

        $val = preg_replace('#^https?://(www\.)?github\.com/#i', '', $val) ?? $val;
        $val = preg_replace('#\.git$#i', '', $val) ?? $val;
        $val = trim($val, "/ \t\n\r\0\x0B");

        if (!preg_match('#^[a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+$#', $val)) {
            throw new RuntimeException('Invalid GitHub repository format. Use "owner/repository" (e.g. Hasnain1385/Pterodactyl-CloudflareSRV).');
        }

        return $val;
    }

    /**
     * Query GitHub public repository for latest release or main-branch conf.yml version.
     *
     * @return array{
     *   repo: string,
     *   current_version: string,
     *   latest_version: string,
     *   update_available: bool,
     *   release_notes: string,
     *   release_url: string,
     *   download_url: string,
     *   source_type: string,
     *   published_at: ?string,
     *   checked_at: string
     * }
     */
    public function checkForUpdates(bool $persist = true): array
    {
        $setting = CloudflareSrvSetting::current();
        $repo = $this->normalizeRepo($setting->github_repo);
        $currentVersion = $this->getInstalledVersion();

        $headers = [
            'User-Agent' => 'Pterodactyl-CloudflareSRV-Updater/1.0',
            'Accept' => 'application/vnd.github+json',
        ];

        $releaseRes = Http::withHeaders($headers)
            ->connectTimeout(6)
            ->timeout(12)
            ->get("https://api.github.com/repos/{$repo}/releases/latest");

        $latestVersion = null;
        $releaseNotes = '';
        $releaseUrl = "https://github.com/{$repo}";
        $downloadUrl = '';
        $sourceType = 'archive';
        $publishedAt = null;

        if ($releaseRes->successful()) {
            $release = $releaseRes->json();
            if (is_array($release) && !empty($release['tag_name'])) {
                $latestVersion = ltrim(trim((string) $release['tag_name']), 'vV');
                $releaseNotes = trim((string) ($release['body'] ?? ''));
                $releaseUrl = (string) ($release['html_url'] ?? $releaseUrl);
                $publishedAt = isset($release['published_at']) ? (string) $release['published_at'] : null;

                foreach ($release['assets'] ?? [] as $asset) {
                    if (!is_array($asset)) {
                        continue;
                    }
                    $assetName = strtolower((string) ($asset['name'] ?? ''));
                    if (str_ends_with($assetName, '.blueprint') && !empty($asset['browser_download_url'])) {
                        $downloadUrl = (string) $asset['browser_download_url'];
                        $sourceType = 'blueprint_asset';
                        break;
                    }
                }

                if ($downloadUrl === '' && !empty($release['zipball_url'])) {
                    $downloadUrl = (string) $release['zipball_url'];
                    $sourceType = 'release_zipball';
                }
            }
        }

        // Fall back to main / master branch if no GitHub Release exists yet.
        if ($latestVersion === null || $downloadUrl === '') {
            $branchFound = null;
            foreach (['main', 'master'] as $branch) {
                $confRes = Http::withHeaders(['User-Agent' => 'Pterodactyl-CloudflareSRV-Updater/1.0'])
                    ->connectTimeout(6)
                    ->timeout(12)
                    ->get("https://raw.githubusercontent.com/{$repo}/{$branch}/conf.yml");

                if ($confRes->successful()) {
                    $parsed = $this->parseVersionFromConf($confRes->body());
                    if ($parsed !== null) {
                        $latestVersion = $parsed;
                        $branchFound = $branch;
                        break;
                    }
                }
            }

            if ($branchFound === null || $latestVersion === null) {
                $status = $releaseRes->status();
                throw new RuntimeException("Unable to inspect updates from GitHub repo {$repo} (HTTP {$status}). Ensure the repository is public and contains conf.yml.");
            }

            $releaseUrl = "https://github.com/{$repo}/tree/{$branchFound}";
            $releaseNotes = "Tracking public branch '{$branchFound}' from {$repo}.";

            $blueprintRawUrl = "https://raw.githubusercontent.com/{$repo}/{$branchFound}/cloudflaresrv.blueprint";
            $headRes = Http::withHeaders(['User-Agent' => 'Pterodactyl-CloudflareSRV-Updater/1.0'])
                ->connectTimeout(5)
                ->timeout(8)
                ->head($blueprintRawUrl);

            if ($headRes->successful()) {
                $downloadUrl = $blueprintRawUrl;
                $sourceType = 'blueprint_branch';
            } else {
                $downloadUrl = "https://github.com/{$repo}/archive/refs/heads/{$branchFound}.zip";
                $sourceType = 'branch_archive';
            }
        }

        $updateAvailable = version_compare($latestVersion, $currentVersion, '>');

        if ($persist) {
            $setting->forceFill([
                'last_known_version' => $latestVersion,
                'last_update_check_at' => now(),
            ])->save();
        }

        return [
            'repo' => $repo,
            'current_version' => $currentVersion,
            'latest_version' => $latestVersion,
            'update_available' => $updateAvailable,
            'release_notes' => $releaseNotes,
            'release_url' => $releaseUrl,
            'download_url' => $downloadUrl,
            'source_type' => $sourceType,
            'published_at' => $publishedAt,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Download the latest package from GitHub and apply an in-place update.
     *
     * @return array{
     *   version: string,
     *   method: 'blueprint_cli'|'in_place_backend',
     *   blueprint_path: string,
     *   frontend_rebuild_recommended: bool,
     *   message: string
     * }
     */
    public function applyUpdate(bool $force = false): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension (php-zip) is required to unpack updates.');
        }

        $info = $this->checkForUpdates(true);
        if (!$force && !$info['update_available']) {
            return [
                'version' => $info['current_version'],
                'method' => 'in_place_backend',
                'blueprint_path' => '',
                'frontend_rebuild_recommended' => false,
                'message' => "Already running the latest version (v{$info['current_version']}).",
            ];
        }

        $workDir = storage_path('app/cloudflaresrv-updates');
        $extractDir = $workDir . '/extracted_' . uniqid();
        $downloadPath = $workDir . '/download_' . uniqid() . '.zip';
        $stagedBlueprint = $workDir . '/cloudflaresrv.blueprint';

        File::ensureDirectoryExists($workDir);

        try {
            $downloadRes = Http::withHeaders([
                'User-Agent' => 'Pterodactyl-CloudflareSRV-Updater/1.0',
            ])
                ->connectTimeout(10)
                ->timeout(60)
                ->sink($downloadPath)
                ->get($info['download_url']);

            if (!$downloadRes->successful() || !is_file($downloadPath) || filesize($downloadPath) < 256) {
                throw new RuntimeException('Failed to download update package from GitHub (HTTP ' . $downloadRes->status() . ').');
            }

            $sourceRoot = $this->extractAndLocateExtensionRoot($downloadPath, $extractDir);
            $this->buildCleanBlueprintArchive($sourceRoot, $stagedBlueprint);

            $dashboardChanged = File::isDirectory($sourceRoot . '/dashboard');

            // Prefer full Blueprint CLI rebuild when running in CLI / privileged environment.
            if ($this->tryBlueprintCliInstall($stagedBlueprint)) {
                $this->runMigrationsAndClearCaches();

                return [
                    'version' => $info['latest_version'],
                    'method' => 'blueprint_cli',
                    'blueprint_path' => $stagedBlueprint,
                    'frontend_rebuild_recommended' => false,
                    'message' => "Successfully updated Cloudflare SRV to v{$info['latest_version']} via Blueprint CLI.",
                ];
            }

            // Otherwise apply a safe atomic in-place backend + Blade + migrations update.
            $this->applyBackendAndViewsInPlace($sourceRoot);
            $this->runMigrationsAndClearCaches();

            $msg = "Updated backend, routes, migrations & admin UI in-place to v{$info['latest_version']}.";
            if ($dashboardChanged) {
                $msg .= " Package staged at {$stagedBlueprint} — run `blueprint -i {$stagedBlueprint}` over SSH if React dashboard components changed.";
            }

            return [
                'version' => $info['latest_version'],
                'method' => 'in_place_backend',
                'blueprint_path' => $stagedBlueprint,
                'frontend_rebuild_recommended' => $dashboardChanged,
                'message' => $msg,
            ];
        } finally {
            if (is_file($downloadPath)) {
                @unlink($downloadPath);
            }
            if (File::isDirectory($extractDir)) {
                File::deleteDirectory($extractDir);
            }
        }
    }

    private function extractAndLocateExtensionRoot(string $zipPath, string $extractDir): string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Downloaded file is not a valid ZIP / Blueprint archive.');
        }

        File::ensureDirectoryExists($extractDir);

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if ($entry === false) {
                continue;
            }
            if (str_contains($entry, '..') || str_starts_with($entry, '/') || str_starts_with($entry, '\\')) {
                $zip->close();
                throw new RuntimeException('Unsafe path entry detected in update archive.');
            }
        }

        $zip->extractTo($extractDir);
        $zip->close();

        // Check root first (standard .blueprint archive).
        if (is_file($extractDir . '/conf.yml')) {
            $this->assertValidExtensionConf($extractDir . '/conf.yml');

            return $extractDir;
        }

        // Check one directory deep (GitHub zipball / branch archive).
        foreach (File::directories($extractDir) as $subDir) {
            if (is_file($subDir . '/conf.yml')) {
                $this->assertValidExtensionConf($subDir . '/conf.yml');

                return $subDir;
            }
        }

        throw new RuntimeException('Update archive does not contain a valid conf.yml for cloudflaresrv.');
    }

    private function assertValidExtensionConf(string $confPath): void
    {
        $content = (string) file_get_contents($confPath);
        if (!preg_match('/^\s*identifier\s*:\s*[\'"]?cloudflaresrv[\'"]?\s*$/m', $content)) {
            throw new RuntimeException('Update package identifier mismatch (expected cloudflaresrv).');
        }
    }

    private function buildCleanBlueprintArchive(string $sourceRoot, string $outFile): void
    {
        $zip = new ZipArchive();
        if ($zip->open($outFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to write staged blueprint package.');
        }

        $includeFiles = ['conf.yml', 'README.md', 'icon.svg'];
        $includeDirs = ['admin', 'app', 'dashboard', 'data', 'database', 'routers'];

        foreach ($includeFiles as $file) {
            $full = $sourceRoot . '/' . $file;
            if (is_file($full)) {
                $zip->addFile($full, $file);
            }
        }

        foreach ($includeDirs as $dir) {
            $dirPath = $sourceRoot . '/' . $dir;
            if (!File::isDirectory($dirPath)) {
                continue;
            }

            foreach (File::allFiles($dirPath) as $fileInfo) {
                $relPath = $dir . '/' . ltrim(str_replace($dirPath, '', $fileInfo->getPathname()), '/\\');
                $relPath = str_replace('\\', '/', $relPath);
                $zip->addFile($fileInfo->getPathname(), $relPath);
            }
        }

        $zip->close();
    }

    private function tryBlueprintCliInstall(string $blueprintFile): bool
    {
        // Only run Blueprint CLI directly when executing from console (artisan CLI) and blueprint.sh exists.
        if (!app()->runningInConsole()) {
            return false;
        }

        $panelDir = base_path();
        $blueprintSh = $panelDir . '/blueprint.sh';
        if (!is_file($blueprintSh) && !shell_exec('command -v blueprint 2>/dev/null')) {
            return false;
        }

        $cmd = is_file($blueprintSh)
            ? 'cd ' . escapeshellarg($panelDir) . ' && bash ' . escapeshellarg($blueprintSh) . ' -i ' . escapeshellarg($blueprintFile) . ' < /dev/null 2>&1'
            : 'cd ' . escapeshellarg($panelDir) . ' && blueprint -i ' . escapeshellarg($blueprintFile) . ' < /dev/null 2>&1';

        $output = [];
        $code = 0;
        exec($cmd, $output, $code);

        if ($code !== 0) {
            Log::warning('[CloudflareSRV] Blueprint CLI update returned non-zero exit code, falling back to in-place PHP update.', [
                'exit_code' => $code,
                'output' => implode("\n", array_slice($output, -15)),
            ]);

            return false;
        }

        return true;
    }

    private function applyBackendAndViewsInPlace(string $sourceRoot): void
    {
        // 1. Sync app/* -> app/BlueprintFramework/Extensions/cloudflaresrv/*
        $appTarget = app_path('BlueprintFramework/Extensions/cloudflaresrv');
        if (File::isDirectory($sourceRoot . '/app') && File::isDirectory($appTarget)) {
            $this->copyDirectoryChecked($sourceRoot . '/app', $appTarget);
        }

        // 2. Sync admin/controller.php
        $controllerSrc = $sourceRoot . '/admin/controller.php';
        $controllerDst = app_path('Http/Controllers/Admin/Extensions/cloudflaresrv/cloudflaresrvExtensionController.php');
        if (is_file($controllerSrc) && is_dir(dirname($controllerDst))) {
            $this->copyFileChecked($controllerSrc, $controllerDst);
        }

        // 3. Sync admin/view.blade.php cleanly inside Blueprint's existing wrapper markers.
        $viewSrc = $sourceRoot . '/admin/view.blade.php';
        $viewDst = resource_path('views/admin/extensions/cloudflaresrv/index.blade.php');
        if (is_file($viewSrc) && is_file($viewDst)) {
            $newInner = (string) file_get_contents($viewSrc);
            $existingBlade = (string) file_get_contents($viewDst);

            $startMarker = '<!-- CFSRV_VIEW_START -->';
            $endMarker = '<!-- CFSRV_VIEW_END -->';

            $startPos = strpos($existingBlade, $startMarker);
            $endPos = strpos($existingBlade, $endMarker);

            if ($startPos !== false && $endPos !== false && $endPos > $startPos) {
                $updatedBlade = substr($existingBlade, 0, $startPos)
                    . $newInner
                    . substr($existingBlade, $endPos + strlen($endMarker));

                if (!str_contains($updatedBlade, $startMarker)) {
                    $updatedBlade = substr($existingBlade, 0, $startPos)
                        . $startMarker . "\n" . $newInner . "\n" . $endMarker
                        . substr($existingBlade, $endPos + strlen($endMarker));
                }

                $this->writeAtomic($viewDst, $updatedBlade);
            }
        }

        // 4. Sync client router if Blueprint router path exists.
        $routerSrc = $sourceRoot . '/routers/client.php';
        $routerDst = base_path('routes/blueprint/client/cloudflaresrv.php');
        if (is_file($routerSrc) && is_dir(dirname($routerDst))) {
            $this->copyFileChecked($routerSrc, $routerDst);
        }

        // 5. Copy database migrations.
        $migSrc = $sourceRoot . '/database/migrations';
        $migDst = database_path('migrations');
        if (File::isDirectory($migSrc) && File::isDirectory($migDst)) {
            $this->copyDirectoryChecked($migSrc, $migDst);
        }

        // 6. Keep Blueprint private conf.yml + icon synced when writable.
        $privateDir = base_path('.blueprint/extensions/cloudflaresrv/private');
        if (File::isDirectory($privateDir) && is_writable($privateDir)) {
            foreach (['conf.yml', 'icon.svg'] as $metaFile) {
                if (is_file($sourceRoot . '/' . $metaFile)) {
                    @copy($sourceRoot . '/' . $metaFile, $privateDir . '/' . $metaFile);
                }
            }
        }
    }

    private function runMigrationsAndClearCaches(): void
    {
        try {
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('view:clear');
            Artisan::call('route:clear');
            Artisan::call('config:clear');
        } catch (Throwable $e) {
            Log::warning('[CloudflareSRV] Post-update artisan step warning: ' . $e->getMessage());
        }
    }

    private function copyDirectoryChecked(string $src, string $dst): void
    {
        foreach (File::allFiles($src) as $file) {
            $rel = ltrim(str_replace($src, '', $file->getPathname()), '/\\');
            $targetPath = $dst . '/' . $rel;
            File::ensureDirectoryExists(dirname($targetPath));
            $this->copyFileChecked($file->getPathname(), $targetPath);
        }
    }

    private function copyFileChecked(string $src, string $dst): void
    {
        if (!is_writable(dirname($dst)) && (!is_file($dst) || !is_writable($dst))) {
            throw new RuntimeException("Insufficient file permissions to write {$dst} from the web process. Run `php artisan cloudflaresrv:update` via SSH.");
        }

        $content = file_get_contents($src);
        if ($content === false) {
            throw new RuntimeException("Unable to read update file {$src}.");
        }

        $this->writeAtomic($dst, $content);
    }

    private function writeAtomic(string $dst, string $content): void
    {
        $tmp = $dst . '.cfsrv_tmp';
        if (file_put_contents($tmp, $content) === false || !rename($tmp, $dst)) {
            @unlink($tmp);
            throw new RuntimeException("Failed to write updated file {$dst}.");
        }
    }

    private function parseVersionFromConf(string $yaml): ?string
    {
        if (preg_match('/^\s*version\s*:\s*[\'"]?([0-9]+\.[0-9]+\.[0-9]+(?:[-+][a-zA-Z0-9.-]+)?)[\'"]?\s*$/m', $yaml, $m)) {
            return $m[1];
        }

        return null;
    }
}
