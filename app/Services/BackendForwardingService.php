<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services;

use Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models\CloudflareSrvVelocityProxy;
use Pterodactyl\Models\Server;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Throwable;

class BackendForwardingService
{
    /**
     * Configure a backend server's config files via Wings so Velocity forwards real player IPs/UUIDs.
     *
     * @return array{configured: bool, changed: bool, status: string}
     */
    public function configureServer(
        Server $server,
        string $forwardingMode,
        bool $velocityOnlineMode,
        ?string $secret
    ): array {
        $mode = strtolower(trim($forwardingMode));
        if ($mode === '' || $mode === CloudflareSrvVelocityProxy::FORWARDING_NONE) {
            return [
                'configured' => true,
                'changed' => false,
                'status' => 'Forwarding disabled',
            ];
        }

        /** @var DaemonFileRepository $fileRepo */
        $fileRepo = app(DaemonFileRepository::class);

        $anyChanged = false;
        $notes = [];

        // 1. Ensure online-mode=false in server.properties.
        $props = $this->tryReadFile($fileRepo, $server, 'server.properties');
        if ($props !== null) {
            $patchedProps = $this->patchServerProperties($props);
            if ($patchedProps['changed']) {
                $fileRepo->setServer($server)->putContent('server.properties', $patchedProps['content']);
                $anyChanged = true;
                $notes[] = 'server.properties';
            }
        }

        // 2. Configure Paper / Purpur / Folia / Spigot / FabricProxy-Lite.
        $backendConfigured = false;

        if ($mode === CloudflareSrvVelocityProxy::FORWARDING_MODERN) {
            if (empty($secret)) {
                return [
                    'configured' => false,
                    'changed' => $anyChanged,
                    'status' => 'Missing forwarding.secret on proxy',
                ];
            }

            $onlineBool = $velocityOnlineMode ? 'true' : 'false';
            $quotedSecret = "'" . str_replace("'", "''", $secret) . "'";

            $paperGlobal = $this->tryReadFile($fileRepo, $server, 'config/paper-global.yml');
            if ($paperGlobal !== null) {
                $patched = $this->patchNestedYaml($paperGlobal, ['proxies', 'velocity'], [
                    'enabled' => 'true',
                    'online-mode' => $onlineBool,
                    'secret' => $quotedSecret,
                ]);
                if ($patched['changed']) {
                    $fileRepo->setServer($server)->putContent('config/paper-global.yml', $patched['content']);
                    $anyChanged = true;
                    $notes[] = 'paper-global.yml';
                }
                $backendConfigured = true;
            } else {
                $legacyPaper = $this->tryReadFile($fileRepo, $server, 'paper.yml');
                if ($legacyPaper !== null) {
                    $patched = $this->patchNestedYaml($legacyPaper, ['settings', 'velocity-support'], [
                        'enabled' => 'true',
                        'online-mode' => $onlineBool,
                        'secret' => $quotedSecret,
                    ]);
                    if ($patched['changed']) {
                        $fileRepo->setServer($server)->putContent('paper.yml', $patched['content']);
                        $anyChanged = true;
                        $notes[] = 'paper.yml';
                    }
                    $backendConfigured = true;
                } else {
                    $fabricToml = $this->tryReadFile($fileRepo, $server, 'config/FabricProxy-Lite.toml');
                    if ($fabricToml !== null) {
                        $patched = $this->patchFabricProxyLite($fabricToml, $velocityOnlineMode, $secret);
                        if ($patched['changed']) {
                            $fileRepo->setServer($server)->putContent('config/FabricProxy-Lite.toml', $patched['content']);
                            $anyChanged = true;
                            $notes[] = 'FabricProxy-Lite.toml';
                        }
                        $backendConfigured = true;
                    }
                }
            }
        } elseif (in_array($mode, [CloudflareSrvVelocityProxy::FORWARDING_LEGACY, CloudflareSrvVelocityProxy::FORWARDING_BUNGEEGUARD], true)) {
            $spigot = $this->tryReadFile($fileRepo, $server, 'spigot.yml');
            if ($spigot !== null) {
                $patched = $this->patchNestedYaml($spigot, ['settings'], [
                    'bungeecord' => 'true',
                ]);
                if ($patched['changed']) {
                    $fileRepo->setServer($server)->putContent('spigot.yml', $patched['content']);
                    $anyChanged = true;
                    $notes[] = 'spigot.yml';
                }
                $backendConfigured = true;
            }
        }

        if (!$backendConfigured) {
            return [
                'configured' => false,
                'changed' => $anyChanged,
                'status' => 'Waiting for server config files (start server once)',
            ];
        }

        $status = $anyChanged
            ? 'Updated ' . implode(', ', $notes) . ' (restart backend if running)'
            : 'Configured (' . $mode . ')';

        return [
            'configured' => true,
            'changed' => $anyChanged,
            'status' => $status,
        ];
    }

    /**
     * @return array{changed: bool, content: string}
     */
    public function patchServerProperties(string $content): array
    {
        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = $normalized === '' ? [] : explode("\n", $normalized);
        $found = false;

        foreach ($lines as $idx => $line) {
            if (preg_match('/^\s*online-mode\s*=\s*(.*)$/i', $line, $m)) {
                $found = true;
                if (strtolower(trim($m[1])) !== 'false') {
                    $lines[$idx] = 'online-mode=false';
                }
                break;
            }
        }

        if (!$found) {
            $lines[] = 'online-mode=false';
        }

        $updated = implode($eol, $lines);
        if ($updated !== '' && !str_ends_with($updated, $eol)) {
            $updated .= $eol;
        }

        return [
            'changed' => $updated !== $content,
            'content' => $updated,
        ];
    }

    /**
     * Surgically update nested YAML keys while preserving comments, indentation, and unrelated keys.
     *
     * @param  string[]  $path
     * @param  array<string, string>  $updates
     * @return array{changed: bool, content: string}
     */
    public function patchNestedYaml(string $yaml, array $path, array $updates): array
    {
        $eol = str_contains($yaml, "\r\n") ? "\r\n" : "\n";
        $normalized = str_replace(["\r\n", "\r"], "\n", $yaml);
        $lines = $normalized === '' ? [] : explode("\n", $normalized);

        $parentStart = 0;
        $parentEnd = count($lines) - 1;
        $parentIndent = -2;

        foreach ($path as $segment) {
            $foundIdx = null;
            $foundIndent = 0;

            for ($i = $parentStart; $i <= $parentEnd; $i++) {
                $line = $lines[$i];
                if ($this->isBlankOrYamlComment($line)) {
                    continue;
                }

                $indent = $this->leadingSpaces($line);
                if ($parentIndent >= 0 && $indent <= $parentIndent && $i > $parentStart) {
                    break;
                }

                // Match exact segment header at direct child level (or top-level when parentIndent < 0).
                if ($this->matchesYamlKey($line, $segment)) {
                    if ($parentIndent < 0 && $indent === 0) {
                        $foundIdx = $i;
                        $foundIndent = $indent;
                        break;
                    }
                    if ($parentIndent >= 0 && $indent > $parentIndent) {
                        $foundIdx = $i;
                        $foundIndent = $indent;
                        break;
                    }
                }
            }

            if ($foundIdx === null) {
                $insertIndent = $parentIndent < 0 ? 0 : $parentIndent + 2;
                $insertAt = $this->findSectionInsertIndex($lines, $parentStart, $parentEnd);
                $prefix = str_repeat(' ', $insertIndent);
                $lines = array_merge(
                    array_slice($lines, 0, $insertAt),
                    [$prefix . $segment . ':'],
                    array_slice($lines, $insertAt)
                );
                $foundIdx = $insertAt;
                $foundIndent = $insertIndent;
            }

            // Compute block range for this newly matched or inserted section.
            $blockEnd = count($lines) - 1;
            for ($j = $foundIdx + 1; $j < count($lines); $j++) {
                if ($this->isBlankOrYamlComment($lines[$j])) {
                    continue;
                }
                if ($this->leadingSpaces($lines[$j]) <= $foundIndent) {
                    $blockEnd = $j - 1;
                    break;
                }
            }

            $parentStart = $foundIdx + 1;
            $parentEnd = $blockEnd;
            $parentIndent = $foundIndent;
        }

        // Determine child indentation inside the target block.
        $childIndentCount = $parentIndent + 2;
        for ($i = $parentStart; $i <= $parentEnd; $i++) {
            if ($this->isBlankOrYamlComment($lines[$i])) {
                continue;
            }
            $childIndentCount = $this->leadingSpaces($lines[$i]);
            break;
        }
        $childIndent = str_repeat(' ', max(0, $childIndentCount));

        $handled = [];
        for ($i = $parentStart; $i <= $parentEnd; $i++) {
            $line = $lines[$i];
            if ($this->isBlankOrYamlComment($line)) {
                continue;
            }
            if ($this->leadingSpaces($line) !== $childIndentCount) {
                continue;
            }

            foreach ($updates as $key => $value) {
                if ($this->matchesYamlKey($line, $key)) {
                    $handled[$key] = true;
                    $desired = $childIndent . $key . ': ' . $value;
                    if (rtrim($line) !== $desired) {
                        $lines[$i] = $desired;
                    }
                    break;
                }
            }
        }

        $missingLines = [];
        foreach ($updates as $key => $value) {
            if (!isset($handled[$key])) {
                $missingLines[] = $childIndent . $key . ': ' . $value;
            }
        }

        if (!empty($missingLines)) {
            $insertAt = $this->findSectionInsertIndex($lines, $parentStart, $parentEnd);
            $lines = array_merge(
                array_slice($lines, 0, $insertAt),
                $missingLines,
                array_slice($lines, $insertAt)
            );
        }

        $updated = implode($eol, $lines);
        if ($updated !== '' && !str_ends_with($updated, $eol)) {
            $updated .= $eol;
        }

        return [
            'changed' => $updated !== $yaml,
            'content' => $updated,
        ];
    }

    /**
     * @return array{changed: bool, content: string}
     */
    public function patchFabricProxyLite(string $toml, bool $velocityOnlineMode, string $secret): array
    {
        $eol = str_contains($toml, "\r\n") ? "\r\n" : "\n";
        $normalized = str_replace(["\r\n", "\r"], "\n", $toml);
        $lines = $normalized === '' ? [] : explode("\n", $normalized);

        $onlineVal = $velocityOnlineMode ? 'true' : 'false';
        $escapedSecret = str_replace(['\\', '"'], ['\\\\', '\\"'], $secret);
        $foundOnline = false;
        $foundSecret = false;

        foreach ($lines as $idx => $line) {
            if (preg_match('/^\s*hackOnlineMode\s*=/i', $line)) {
                $foundOnline = true;
                $lines[$idx] = 'hackOnlineMode = ' . $onlineVal;
            } elseif (preg_match('/^\s*secret\s*=/i', $line)) {
                $foundSecret = true;
                $lines[$idx] = 'secret = "' . $escapedSecret . '"';
            }
        }

        if (!$foundOnline) {
            $lines[] = 'hackOnlineMode = ' . $onlineVal;
        }
        if (!$foundSecret) {
            $lines[] = 'secret = "' . $escapedSecret . '"';
        }

        $updated = implode($eol, $lines);
        if ($updated !== '' && !str_ends_with($updated, $eol)) {
            $updated .= $eol;
        }

        return [
            'changed' => $updated !== $toml,
            'content' => $updated,
        ];
    }

    private function tryReadFile(DaemonFileRepository $fileRepo, Server $server, string $path): ?string
    {
        try {
            return $fileRepo->setServer($server)->getContent($path);
        } catch (Throwable) {
            return null;
        }
    }

    private function isBlankOrYamlComment(string $line): bool
    {
        $trimmed = trim($line);

        return $trimmed === '' || str_starts_with($trimmed, '#');
    }

    private function leadingSpaces(string $line): int
    {
        $expanded = str_replace("\t", '  ', $line);
        preg_match('/^( *)/', $expanded, $m);

        return strlen($m[1] ?? '');
    }

    private function matchesYamlKey(string $line, string $key): bool
    {
        return preg_match('/^\s*' . preg_quote($key, '/') . '\s*:/', $line) === 1;
    }

    /**
     * Find insertion index right after the last non-blank line within [start, end].
     *
     * @param  string[]  $lines
     */
    private function findSectionInsertIndex(array $lines, int $start, int $end): int
    {
        for ($i = min($end, count($lines) - 1); $i >= $start; $i--) {
            if (trim($lines[$i]) !== '') {
                return $i + 1;
            }
        }

        return min($start, count($lines));
    }
}
