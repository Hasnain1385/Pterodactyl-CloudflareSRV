<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CloudflareApiClient
{
    private const BASE_URL = 'https://api.cloudflare.com/client/v4';

    private function client(string $apiToken): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withToken($apiToken)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(12);
    }

    /**
     * Verify API token access to the configured Zone ID.
     *
     * @return array{id: string, name: string, status: string}
     */
    public function verifyZone(string $apiToken, string $zoneId): array
    {
        $response = $this->client($apiToken)->get("/zones/{$zoneId}");
        $data = $this->unwrap($response->json(), $response->status(), 'Failed to verify Cloudflare zone');

        return [
            'id' => (string) ($data['id'] ?? $zoneId),
            'name' => (string) ($data['name'] ?? ''),
            'status' => (string) ($data['status'] ?? 'unknown'),
        ];
    }

    /**
     * Fetch a single DNS record by ID, returning null if it no longer exists.
     */
    public function getRecord(string $apiToken, string $zoneId, string $recordId): ?array
    {
        $response = $this->client($apiToken)->get("/zones/{$zoneId}/dns_records/{$recordId}");
        if ($response->status() === 404) {
            return null;
        }

        return $this->unwrap($response->json(), $response->status(), 'Failed to fetch Cloudflare DNS record');
    }

    /**
     * Fetch all SRV records in the zone (up to 1,000 records) for endpoint tracking and deduplication.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSrvRecords(string $apiToken, string $zoneId): array
    {
        $all = [];
        $page = 1;

        do {
            $response = $this->client($apiToken)->get("/zones/{$zoneId}/dns_records", [
                'type' => 'SRV',
                'per_page' => 100,
                'page' => $page,
            ]);

            $json = $response->json();
            $records = $this->unwrap($json, $response->status(), 'Failed to list Cloudflare SRV records');
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (is_array($record)) {
                        $all[] = $record;
                    }
                }
            }

            $totalPages = (int) ($json['result_info']['total_pages'] ?? 1);
            $page++;
        } while ($page <= $totalPages && $page <= 10);

        return $all;
    }

    /**
     * Fetch all matching SRV records for an exact FQDN.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findSrvRecords(string $apiToken, string $zoneId, string $fqdn): array
    {
        $response = $this->client($apiToken)->get("/zones/{$zoneId}/dns_records", [
            'type' => 'SRV',
            'name' => $fqdn,
            'per_page' => 20,
        ]);

        $records = $this->unwrap($response->json(), $response->status(), 'Failed to query Cloudflare DNS records');
        if (!is_array($records) || empty($records)) {
            return [];
        }

        $matches = [];
        foreach ($records as $record) {
            if (is_array($record) && strtolower((string) ($record['name'] ?? '')) === strtolower($fqdn)) {
                $matches[] = $record;
            }
        }

        return $matches;
    }

    /**
     * Look up an existing SRV record by exact FQDN.
     */
    public function findSrvRecord(string $apiToken, string $zoneId, string $fqdn): ?array
    {
        $matches = $this->findSrvRecords($apiToken, $zoneId, $fqdn);

        return $matches[0] ?? null;
    }

    /**
     * Fetch all matching A, AAAA, or CNAME records for an exact FQDN.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAddressRecords(string $apiToken, string $zoneId, string $type, string $fqdn): array
    {
        $recordType = $this->normalizeHostRecordType($type);
        $response = $this->client($apiToken)->get("/zones/{$zoneId}/dns_records", [
            'type' => $recordType,
            'name' => $fqdn,
            'per_page' => 20,
        ]);

        $records = $this->unwrap($response->json(), $response->status(), "Failed to query Cloudflare {$recordType} records");
        if (!is_array($records) || empty($records)) {
            return [];
        }

        $matches = [];
        foreach ($records as $record) {
            if (is_array($record) && strtolower((string) ($record['name'] ?? '')) === strtolower($fqdn)) {
                $matches[] = $record;
            }
        }

        return $matches;
    }

    /**
     * Create an unproxied (DNS-only) A, AAAA, or CNAME record.
     */
    public function createAddressRecord(
        string $apiToken,
        string $zoneId,
        string $type,
        string $fqdn,
        string $content,
        int $ttl = 120,
        bool $proxied = false
    ): array {
        $recordType = $this->normalizeHostRecordType($type);

        $response = $this->client($apiToken)->post("/zones/{$zoneId}/dns_records", [
            'type' => $recordType,
            'name' => $fqdn,
            'content' => $content,
            'ttl' => $ttl,
            'proxied' => $proxied,
        ]);

        return $this->unwrap($response->json(), $response->status(), "Failed to create Cloudflare {$recordType} record");
    }

    /**
     * Update an existing A, AAAA, or CNAME record by ID. Returns null if the record ID was not found (404).
     */
    public function updateAddressRecord(
        string $apiToken,
        string $zoneId,
        string $recordId,
        string $type,
        string $fqdn,
        string $content,
        int $ttl = 120,
        bool $proxied = false
    ): ?array {
        $recordType = $this->normalizeHostRecordType($type);

        $response = $this->client($apiToken)->put("/zones/{$zoneId}/dns_records/{$recordId}", [
            'type' => $recordType,
            'name' => $fqdn,
            'content' => $content,
            'ttl' => $ttl,
            'proxied' => $proxied,
        ]);

        if ($response->status() === 404) {
            return null;
        }

        $json = $response->json();
        if (is_array($json) && $this->isNotFoundError($json)) {
            return null;
        }

        return $this->unwrap($json, $response->status(), "Failed to update Cloudflare {$recordType} record");
    }

    private function normalizeHostRecordType(string $type): string
    {
        return match (strtoupper(trim($type))) {
            'AAAA' => 'AAAA',
            'CNAME' => 'CNAME',
            default => 'A',
        };
    }

    /**
     * Create a Cloudflare SRV record.
     */
    public function createSrvRecord(
        string $apiToken,
        string $zoneId,
        string $service,
        string $protocol,
        string $joinHost,
        int $priority,
        int $weight,
        int $port,
        string $target,
        int $ttl = 120
    ): array {
        $fqdn = "{$service}.{$protocol}.{$joinHost}";

        $response = $this->client($apiToken)->post("/zones/{$zoneId}/dns_records", [
            'type' => 'SRV',
            'name' => $fqdn,
            'data' => [
                'service' => $service,
                'proto' => $protocol,
                'name' => $joinHost,
                'priority' => $priority,
                'weight' => $weight,
                'port' => $port,
                'target' => $target,
            ],
            'ttl' => $ttl,
        ]);

        return $this->unwrap($response->json(), $response->status(), 'Failed to create Cloudflare SRV record');
    }

    /**
     * Update an existing Cloudflare SRV record by ID. Returns null if the record ID was not found (404).
     */
    public function updateSrvRecord(
        string $apiToken,
        string $zoneId,
        string $recordId,
        string $service,
        string $protocol,
        string $joinHost,
        int $priority,
        int $weight,
        int $port,
        string $target,
        int $ttl = 120
    ): ?array {
        $fqdn = "{$service}.{$protocol}.{$joinHost}";

        $response = $this->client($apiToken)->put("/zones/{$zoneId}/dns_records/{$recordId}", [
            'type' => 'SRV',
            'name' => $fqdn,
            'data' => [
                'service' => $service,
                'proto' => $protocol,
                'name' => $joinHost,
                'priority' => $priority,
                'weight' => $weight,
                'port' => $port,
                'target' => $target,
            ],
            'ttl' => $ttl,
        ]);

        if ($response->status() === 404) {
            return null;
        }

        $json = $response->json();
        if (is_array($json) && $this->isNotFoundError($json)) {
            return null;
        }

        return $this->unwrap($json, $response->status(), 'Failed to update Cloudflare SRV record');
    }

    /**
     * Delete a DNS record by ID. Treats missing (404) records as already deleted.
     */
    public function deleteRecord(string $apiToken, string $zoneId, string $recordId): bool
    {
        $response = $this->client($apiToken)->delete("/zones/{$zoneId}/dns_records/{$recordId}");
        if ($response->status() === 404) {
            return true;
        }

        $json = $response->json();
        if (is_array($json) && $this->isNotFoundError($json)) {
            return true;
        }

        $this->unwrap($json, $response->status(), 'Failed to delete Cloudflare SRV record');

        return true;
    }

    private function isNotFoundError(array $json): bool
    {
        foreach ($json['errors'] ?? [] as $err) {
            if (is_array($err) && (int) ($err['code'] ?? 0) === 81044) {
                return true;
            }
        }

        return false;
    }

    private function unwrap(mixed $json, int $httpStatus, string $fallbackMessage): mixed
    {
        if (!is_array($json)) {
            throw new RuntimeException("{$fallbackMessage} (HTTP {$httpStatus}).");
        }

        if (($json['success'] ?? false) === true) {
            return $json['result'] ?? [];
        }

        $messages = [];
        foreach ($json['errors'] ?? [] as $error) {
            if (is_array($error)) {
                $code = $error['code'] ?? null;
                $msg = $error['message'] ?? 'Unknown Cloudflare error';
                $messages[] = $code ? "[{$code}] {$msg}" : $msg;
            }
        }

        $detail = !empty($messages) ? implode('; ', $messages) : "HTTP {$httpStatus}";
        throw new RuntimeException("{$fallbackMessage}: {$detail}");
    }
}
