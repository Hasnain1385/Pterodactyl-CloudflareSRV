<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services;

class VelocityTomlService
{
    public const BLOCK_START = '# BEGIN CLOUDFLARESRV MANAGED';
    public const BLOCK_END = '# END CLOUDFLARESRV MANAGED';

    /**
     * Surgically patch [servers] and [forced-hosts] in velocity.toml while preserving
     * comments, try = [...], manual entries, and all unrelated sections.
     *
     * @param  array<string, string>  $desiredServers      map<velocity_key, ip:port>
     * @param  array<string, string[]>  $desiredForcedHosts map<join_host, velocity_key[]>
     * @param  string[]  $staleServerKeys                  previously managed keys to remove
     * @param  string[]  $staleForcedHosts                 previously managed hostnames to remove
     * @return array{changed: bool, content: string}
     */
    public function patchConfig(
        string $tomlContent,
        array $desiredServers,
        array $desiredForcedHosts,
        array $staleServerKeys = [],
        array $staleForcedHosts = []
    ): array {
        $eol = str_contains($tomlContent, "\r\n") ? "\r\n" : "\n";
        $normalized = str_replace(["\r\n", "\r"], "\n", $tomlContent);
        $lines = $normalized === '' ? [] : explode("\n", $normalized);

        $serverRemoveKeys = $this->buildLowerKeySet(array_merge(array_keys($desiredServers), $staleServerKeys));
        unset($serverRemoveKeys['try']);

        $forcedHostRemoveKeys = $this->buildLowerKeySet(array_merge(array_keys($desiredForcedHosts), $staleForcedHosts));

        $serverManagedLines = $this->buildServerManagedBlock($desiredServers);
        $forcedManagedLines = $this->buildForcedHostManagedBlock($desiredForcedHosts);

        $lines = $this->patchSection($lines, 'servers', $serverRemoveKeys, $serverManagedLines, insertBeforeKeys: ['try']);
        $lines = $this->patchSection($lines, 'forced-hosts', $forcedHostRemoveKeys, $forcedManagedLines);

        $updated = implode($eol, $lines);
        if ($updated !== '' && !str_ends_with($updated, $eol)) {
            $updated .= $eol;
        }

        return [
            'changed' => $updated !== $tomlContent,
            'content' => $updated,
        ];
    }

    /**
     * @param  string[]  $lines
     * @param  array<string, true>  $removeKeysLower
     * @param  string[]  $managedBlockLines
     * @param  string[]  $insertBeforeKeys
     * @return string[]
     */
    private function patchSection(
        array $lines,
        string $sectionName,
        array $removeKeysLower,
        array $managedBlockLines,
        array $insertBeforeKeys = []
    ): array {
        [$startIdx, $endIdx] = $this->locateSectionRange($lines, $sectionName);

        if ($startIdx === null) {
            // Section does not exist yet: append it cleanly at EOF if we have managed entries.
            if (empty($managedBlockLines)) {
                return $lines;
            }

            while (!empty($lines) && trim((string) end($lines)) === '') {
                array_pop($lines);
            }

            if (!empty($lines)) {
                $lines[] = '';
            }
            $lines[] = "[{$sectionName}]";
            foreach ($managedBlockLines as $blockLine) {
                $lines[] = $blockLine;
            }

            return $lines;
        }

        $headerLine = $lines[$startIdx];
        $bodyLines = array_slice($lines, $startIdx + 1, $endIdx - $startIdx);
        $cleanedBody = $this->cleanSectionBody($bodyLines, $removeKeysLower);
        $newBody = $this->insertManagedBlock($cleanedBody, $managedBlockLines, $insertBeforeKeys);

        return array_merge(
            array_slice($lines, 0, $startIdx),
            [$headerLine],
            $newBody,
            array_slice($lines, $endIdx + 1)
        );
    }

    /**
     * Locate inclusive [headerIdx, lastBodyLineIdx] for a top-level [section].
     *
     * @param  string[]  $lines
     * @return array{0: ?int, 1: int}
     */
    private function locateSectionRange(array $lines, string $targetSection): array
    {
        $targetLower = strtolower($targetSection);
        $foundStart = null;
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $section = $this->parseSectionHeader($lines[$i]);
            if ($section === null) {
                continue;
            }

            if ($foundStart !== null) {
                return [$foundStart, $i - 1];
            }

            if (strtolower($section) === $targetLower) {
                $foundStart = $i;
            }
        }

        if ($foundStart !== null) {
            return [$foundStart, $count - 1];
        }

        return [null, -1];
    }

    private function parseSectionHeader(string $line): ?string
    {
        $trimmed = trim($this->stripInlineComment($line));
        // Match single-bracket table headers [name], ignoring array-of-tables [[name]].
        if (preg_match('/^\[([^\]\[]+)\]\s*$/', $trimmed, $m)) {
            $name = trim($m[1]);
            $name = trim($name, "\"'");

            return $name !== '' ? $name : null;
        }

        return null;
    }

    /**
     * Remove previous managed blocks and any conflicting/stale key assignments (including multi-line arrays).
     *
     * @param  string[]  $bodyLines
     * @param  array<string, true>  $removeKeysLower
     * @return string[]
     */
    private function cleanSectionBody(array $bodyLines, array $removeKeysLower): array
    {
        $result = [];
        $inManagedBlock = false;
        $skipMultilineBalance = 0;

        foreach ($bodyLines as $line) {
            $trimmed = trim($line);

            if ($trimmed === self::BLOCK_START) {
                $inManagedBlock = true;
                continue;
            }

            if ($trimmed === self::BLOCK_END) {
                $inManagedBlock = false;
                continue;
            }

            if ($inManagedBlock) {
                continue;
            }

            if ($skipMultilineBalance > 0) {
                $skipMultilineBalance += $this->bracketDelta($line);
                if ($skipMultilineBalance < 0) {
                    $skipMultilineBalance = 0;
                }
                continue;
            }

            $key = $this->extractAssignmentKey($line);
            if ($key !== null && isset($removeKeysLower[strtolower($key)])) {
                $delta = $this->bracketDelta($line);
                if ($delta > 0) {
                    $skipMultilineBalance = $delta;
                }
                continue;
            }

            $result[] = $line;
        }

        return $result;
    }

    /**
     * Insert the managed block cleanly before specified anchor keys (e.g. `try = [...]`), or at section end.
     *
     * @param  string[]  $bodyLines
     * @param  string[]  $managedBlockLines
     * @param  string[]  $insertBeforeKeys
     * @return string[]
     */
    private function insertManagedBlock(array $bodyLines, array $managedBlockLines, array $insertBeforeKeys): array
    {
        if (empty($managedBlockLines)) {
            return $bodyLines;
        }

        $anchorLower = $this->buildLowerKeySet($insertBeforeKeys);
        $insertAt = null;

        if (!empty($anchorLower)) {
            $count = count($bodyLines);
            for ($i = 0; $i < $count; $i++) {
                $key = $this->extractAssignmentKey($bodyLines[$i]);
                if ($key !== null && isset($anchorLower[strtolower($key)])) {
                    $insertAt = $i;
                    break;
                }
            }
        }

        if ($insertAt !== null) {
            $before = array_slice($bodyLines, 0, $insertAt);
            $after = array_slice($bodyLines, $insertAt);

            while (!empty($before) && trim((string) end($before)) === '') {
                array_pop($before);
            }

            $merged = $before;
            if (!empty($merged)) {
                $merged[] = '';
            }
            foreach ($managedBlockLines as $line) {
                $merged[] = $line;
            }
            $merged[] = '';
            foreach ($after as $line) {
                $merged[] = $line;
            }

            return $merged;
        }

        // Preserve trailing blank lines after the managed block so the next [section] keeps spacing.
        $trailingBlanks = [];
        while (!empty($bodyLines) && trim((string) end($bodyLines)) === '') {
            $trailingBlanks[] = array_pop($bodyLines);
        }

        $merged = $bodyLines;
        if (!empty($merged)) {
            $merged[] = '';
        }
        foreach ($managedBlockLines as $line) {
            $merged[] = $line;
        }
        foreach (array_reverse($trailingBlanks) as $blank) {
            $merged[] = $blank;
        }

        return $merged;
    }

    /**
     * @param  array<string, string>  $desiredServers
     * @return string[]
     */
    private function buildServerManagedBlock(array $desiredServers): array
    {
        if (empty($desiredServers)) {
            return [];
        }

        ksort($desiredServers, SORT_NATURAL | SORT_FLAG_CASE);
        $lines = [self::BLOCK_START];

        foreach ($desiredServers as $key => $address) {
            $formattedKey = $this->formatBareOrQuotedKey((string) $key);
            $lines[] = $formattedKey . ' = "' . $this->escapeTomlString((string) $address) . '"';
        }

        $lines[] = self::BLOCK_END;

        return $lines;
    }

    /**
     * @param  array<string, string[]>  $desiredForcedHosts
     * @return string[]
     */
    private function buildForcedHostManagedBlock(array $desiredForcedHosts): array
    {
        if (empty($desiredForcedHosts)) {
            return [];
        }

        ksort($desiredForcedHosts, SORT_NATURAL | SORT_FLAG_CASE);
        $lines = [self::BLOCK_START];

        foreach ($desiredForcedHosts as $host => $targets) {
            $escapedTargets = array_map(
                fn (string $t): string => '"' . $this->escapeTomlString($t) . '"',
                $targets
            );
            $lines[] = '"' . $this->escapeTomlString((string) $host) . '" = [ ' . implode(', ', $escapedTargets) . ' ]';
        }

        $lines[] = self::BLOCK_END;

        return $lines;
    }

    private function extractAssignmentKey(string $line): ?string
    {
        $clean = ltrim($this->stripInlineComment($line));
        if ($clean === '' || str_starts_with($clean, '[')) {
            return null;
        }

        if (preg_match('/^"((?:[^"\\\\]|\\\\.)+)"\s*=/', $clean, $m)) {
            return stripcslashes($m[1]);
        }

        if (preg_match("/^'([^']+)'\s*=/", $clean, $m)) {
            return $m[1];
        }

        if (preg_match('/^([A-Za-z0-9_-]+)\s*=/', $clean, $m)) {
            return $m[1];
        }

        return null;
    }

    private function stripInlineComment(string $line): string
    {
        $inDouble = false;
        $inSingle = false;
        $escaped = false;
        $len = strlen($line);

        for ($i = 0; $i < $len; $i++) {
            $ch = $line[$i];
            if ($escaped) {
                $escaped = false;
                continue;
            }
            if ($inDouble) {
                if ($ch === '\\') {
                    $escaped = true;
                } elseif ($ch === '"') {
                    $inDouble = false;
                }
                continue;
            }
            if ($inSingle) {
                if ($ch === "'") {
                    $inSingle = false;
                }
                continue;
            }

            if ($ch === '"') {
                $inDouble = true;
            } elseif ($ch === "'") {
                $inSingle = true;
            } elseif ($ch === '#') {
                return substr($line, 0, $i);
            }
        }

        return $line;
    }

    private function bracketDelta(string $line): int
    {
        $clean = $this->stripInlineComment($line);
        $inDouble = false;
        $inSingle = false;
        $escaped = false;
        $delta = 0;
        $len = strlen($clean);

        for ($i = 0; $i < $len; $i++) {
            $ch = $clean[$i];
            if ($escaped) {
                $escaped = false;
                continue;
            }
            if ($inDouble) {
                if ($ch === '\\') {
                    $escaped = true;
                } elseif ($ch === '"') {
                    $inDouble = false;
                }
                continue;
            }
            if ($inSingle) {
                if ($ch === "'") {
                    $inSingle = false;
                }
                continue;
            }

            if ($ch === '"') {
                $inDouble = true;
            } elseif ($ch === "'") {
                $inSingle = true;
            } elseif ($ch === '[') {
                $delta++;
            } elseif ($ch === ']') {
                $delta--;
            }
        }

        return $delta;
    }

    private function formatBareOrQuotedKey(string $key): string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
            return $key;
        }

        return '"' . $this->escapeTomlString($key) . '"';
    }

    private function escapeTomlString(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    }

    /**
     * @param  string[]  $keys
     * @return array<string, true>
     */
    private function buildLowerKeySet(array $keys): array
    {
        $set = [];
        foreach ($keys as $key) {
            $clean = strtolower(trim((string) $key));
            if ($clean !== '') {
                $set[$clean] = true;
            }
        }

        return $set;
    }
}
