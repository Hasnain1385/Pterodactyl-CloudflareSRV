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
        array $staleForcedHosts = [],
        bool $cleanPlaceholders = false,
        bool $enablePingPassthrough = false,
        ?string $forwardingMode = null
    ): array {
        $eol = str_contains($tomlContent, "\r\n") ? "\r\n" : "\n";
        $normalized = str_replace(["\r\n", "\r"], "\n", $tomlContent);
        $lines = $normalized === '' ? [] : explode("\n", $normalized);

        $placeholderServerKeys = $cleanPlaceholders ? ['lobby', 'factions', 'minigames'] : [];
        $placeholderForcedHosts = $cleanPlaceholders ? ['lobby.example.com', 'factions.example.com', 'minigames.example.com'] : [];

        $serverRemoveKeys = $this->buildLowerKeySet(array_merge(array_keys($desiredServers), $staleServerKeys, $placeholderServerKeys));
        unset($serverRemoveKeys['try']);

        $forcedHostRemoveKeys = $this->buildLowerKeySet(array_merge(array_keys($desiredForcedHosts), $staleForcedHosts, $placeholderForcedHosts));

        $serverManagedLines = $this->buildServerManagedBlock($desiredServers);
        $forcedManagedLines = $this->buildForcedHostManagedBlock($desiredForcedHosts);

        $lines = $this->patchSection($lines, 'servers', $serverRemoveKeys, $serverManagedLines, insertBeforeKeys: ['try']);
        if ($cleanPlaceholders) {
            $lines = $this->cleanPlaceholderTryList($lines, $placeholderServerKeys);
        }

        $lines = $this->patchSection($lines, 'forced-hosts', $forcedHostRemoveKeys, $forcedManagedLines);

        if ($enablePingPassthrough) {
            $lines = $this->enablePingPassthroughConfig($lines);
        }

        if ($forwardingMode !== null && trim($forwardingMode) !== '') {
            $modeVal = strtolower(trim($forwardingMode)) === 'none' ? 'NONE' : strtolower(trim($forwardingMode));
            $lines = $this->setTopLevelStringKey($lines, 'player-info-forwarding-mode', $modeVal);
        }

        $updated = implode($eol, $lines);
        if ($updated !== '' && !str_ends_with($updated, $eol)) {
            $updated .= $eol;
        }

        return [
            'changed' => $updated !== $tomlContent,
            'content' => $updated,
        ];
    }

    public function readTopLevelBoolean(string $tomlContent, string $key, bool $default = false): bool
    {
        $raw = $this->readTopLevelRawValue($tomlContent, $key);
        if ($raw === null) {
            return $default;
        }

        $lower = strtolower(trim($raw));
        if ($lower === 'true') {
            return true;
        }
        if ($lower === 'false') {
            return false;
        }

        return $default;
    }

    public function readTopLevelString(string $tomlContent, string $key, string $default = ''): string
    {
        $raw = $this->readTopLevelRawValue($tomlContent, $key);
        if ($raw === null) {
            return $default;
        }

        $trimmed = trim($raw);
        if ((str_starts_with($trimmed, '"') && str_ends_with($trimmed, '"'))
            || (str_starts_with($trimmed, "'") && str_ends_with($trimmed, "'"))
        ) {
            return stripcslashes(substr($trimmed, 1, -1));
        }

        return $trimmed !== '' ? $trimmed : $default;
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
            $hadTrailingBlank = false;
            while (!empty($bodyLines) && trim((string) end($bodyLines)) === '') {
                array_pop($bodyLines);
                $hadTrailingBlank = true;
            }
            if ($hadTrailingBlank && !empty($bodyLines)) {
                $bodyLines[] = '';
            }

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

        // Preserve a single trailing blank line separator if the section previously had trailing spacing.
        $hadTrailingBlank = false;
        while (!empty($bodyLines) && trim((string) end($bodyLines)) === '') {
            array_pop($bodyLines);
            $hadTrailingBlank = true;
        }

        $merged = $bodyLines;
        if (!empty($merged)) {
            $merged[] = '';
        }
        foreach ($managedBlockLines as $line) {
            $merged[] = $line;
        }
        if ($hadTrailingBlank) {
            $merged[] = '';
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

    /**
     * Reset `try = [...]` inside [servers] to `try = []` if it only references default placeholders.
     *
     * @param  string[]  $lines
     * @param  string[]  $placeholderKeys
     * @return string[]
     */
    private function cleanPlaceholderTryList(array $lines, array $placeholderKeys): array
    {
        [$startIdx, $endIdx] = $this->locateSectionRange($lines, 'servers');
        if ($startIdx === null) {
            return $lines;
        }

        $placeholderSet = $this->buildLowerKeySet($placeholderKeys);

        for ($i = $startIdx + 1; $i <= $endIdx; $i++) {
            $key = $this->extractAssignmentKey($lines[$i]);
            if ($key === null || strtolower($key) !== 'try') {
                continue;
            }

            // Collect full single or multi-line array expression.
            $endLine = $i;
            $balance = $this->bracketDelta($lines[$i]);
            $collected = [$this->stripInlineComment($lines[$i])];

            while ($balance > 0 && $endLine < $endIdx) {
                $endLine++;
                $balance += $this->bracketDelta($lines[$endLine]);
                $collected[] = $this->stripInlineComment($lines[$endLine]);
            }

            $expr = implode(' ', $collected);
            if (!preg_match('/\[(.*)\]/s', $expr, $m)) {
                break;
            }

            $itemsRaw = trim($m[1]);
            $allPlaceholders = true;
            if ($itemsRaw !== '') {
                preg_match_all('/"([^"]+)"|\'([^\']+)\'/', $itemsRaw, $matches);
                $items = array_filter(array_merge($matches[1], $matches[2]), static fn ($v): bool => $v !== '');
                if (empty($items)) {
                    $allPlaceholders = false;
                } else {
                    foreach ($items as $item) {
                        if (!isset($placeholderSet[strtolower(trim($item))])) {
                            $allPlaceholders = false;
                            break;
                        }
                    }
                }
            }

            if ($allPlaceholders) {
                preg_match('/^(\s*)/', $lines[$i], $indentMatch);
                $indent = $indentMatch[1] ?? '';
                $replacement = [$indent . 'try = []'];

                return array_merge(
                    array_slice($lines, 0, $i),
                    $replacement,
                    array_slice($lines, $endLine + 1)
                );
            }

            break;
        }

        return $lines;
    }

    /**
     * Enable Velocity ping-passthrough so added backend servers display their own MOTD/player count/status.
     *
     * @param  string[]  $lines
     * @return string[]
     */
    private function enablePingPassthroughConfig(array $lines): array
    {
        [$startIdx, $endIdx] = $this->locateSectionRange($lines, 'ping-passthrough');
        if ($startIdx !== null) {
            $enableKeys = ['version' => true, 'players' => true, 'description' => true, 'favicon' => true];
            for ($i = $startIdx + 1; $i <= $endIdx; $i++) {
                $key = $this->extractAssignmentKey($lines[$i]);
                if ($key === null || !isset($enableKeys[strtolower($key)])) {
                    continue;
                }

                if (preg_match('/^(\s*[A-Za-z0-9_-]+\s*=\s*)false(\s*(?:#.*)?)$/i', $lines[$i], $m)) {
                    $lines[$i] = $m[1] . 'true' . $m[2];
                }
            }

            return $lines;
        }

        // Legacy Velocity 3.x top-level key fallback (`ping-passthrough = "DISABLED"`).
        foreach ($lines as $idx => $line) {
            $section = $this->parseSectionHeader($line);
            if ($section !== null) {
                break;
            }

            $key = $this->extractAssignmentKey($line);
            if ($key !== null && strtolower($key) === 'ping-passthrough') {
                if (preg_match('/^(\s*ping-passthrough\s*=\s*)["\']disabled["\'](\s*(?:#.*)?)$/i', $line, $m)) {
                    $lines[$idx] = $m[1] . '"ALL"' . $m[2];
                }
                break;
            }
        }

        return $lines;
    }

    private function readTopLevelRawValue(string $tomlContent, string $targetKey): ?string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $tomlContent);
        $lines = $normalized === '' ? [] : explode("\n", $normalized);
        $targetLower = strtolower($targetKey);

        foreach ($lines as $line) {
            if ($this->parseSectionHeader($line) !== null) {
                break;
            }

            $key = $this->extractAssignmentKey($line);
            if ($key === null || strtolower($key) !== $targetLower) {
                continue;
            }

            $clean = $this->stripInlineComment($line);
            $eqPos = strpos($clean, '=');
            if ($eqPos === false) {
                return null;
            }

            return trim(substr($clean, $eqPos + 1));
        }

        return null;
    }

    /**
     * Set or update a top-level string key (before the first [section]).
     *
     * @param  string[]  $lines
     * @return string[]
     */
    private function setTopLevelStringKey(array $lines, string $targetKey, string $value): array
    {
        $targetLower = strtolower($targetKey);
        $firstSectionIdx = null;

        foreach ($lines as $idx => $line) {
            if ($this->parseSectionHeader($line) !== null) {
                $firstSectionIdx = $idx;
                break;
            }

            $key = $this->extractAssignmentKey($line);
            if ($key !== null && strtolower($key) === $targetLower) {
                $clean = $this->stripInlineComment($line);
                $eqPos = strpos($clean, '=');
                $currentRaw = $eqPos !== false ? trim(substr($clean, $eqPos + 1)) : '';
                $currentUnquoted = trim($currentRaw, "\"' ");
                if (strcasecmp($currentUnquoted, $value) === 0) {
                    return $lines;
                }

                $escaped = $this->escapeTomlString($value);
                $lines[$idx] = "{$targetKey} = \"{$escaped}\"";

                return $lines;
            }
        }

        $newLine = $targetKey . ' = "' . $this->escapeTomlString($value) . '"';
        if ($firstSectionIdx === null) {
            $lines[] = $newLine;

            return $lines;
        }

        return array_merge(
            array_slice($lines, 0, $firstSectionIdx),
            [$newLine, ''],
            array_slice($lines, $firstSectionIdx)
        );
    }
}
