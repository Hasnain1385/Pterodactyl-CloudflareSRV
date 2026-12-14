<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Models\Server;

class CloudflareSrvVelocityProxy extends Model
{
    public const FORWARDING_NONE = 'none';
    public const FORWARDING_LEGACY = 'legacy';
    public const FORWARDING_BUNGEEGUARD = 'bungeeguard';
    public const FORWARDING_MODERN = 'modern';

    protected $table = 'cloudflaresrv_velocity_proxies';

    protected $fillable = [
        'name',
        'enabled',
        'server_id',
        'proxy_target',
        'config_path',
        'reload_command',
        'auto_reload',
        'route_dns_through_proxy',
        'clean_placeholders',
        'enable_ping_passthrough',
        'forwarding_mode',
        'auto_configure_backends',
        'forwarding_secret_encrypted',
        'wildcard_dns_record_id',
        'wildcard_dns_target',
        'node_ids_json',
        'last_synced_at',
        'last_error',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'server_id' => 'integer',
        'auto_reload' => 'boolean',
        'route_dns_through_proxy' => 'boolean',
        'clean_placeholders' => 'boolean',
        'enable_ping_passthrough' => 'boolean',
        'auto_configure_backends' => 'boolean',
        'node_ids_json' => 'array',
        'last_synced_at' => 'datetime',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CloudflareSrvVelocityEntry::class, 'proxy_id');
    }

    /**
     * @return int[]
     */
    public function scopedNodeIds(): array
    {
        if (!is_array($this->node_ids_json)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_filter($this->node_ids_json, 'is_numeric'))));
    }

    public function allowsNodeId(?int $nodeId): bool
    {
        $scoped = $this->scopedNodeIds();
        if (empty($scoped)) {
            return true;
        }

        return $nodeId !== null && in_array($nodeId, $scoped, true);
    }

    public function setForwardingSecret(?string $secret): void
    {
        $clean = trim((string) $secret);
        $this->forwarding_secret_encrypted = $clean !== '' ? Crypt::encryptString($clean) : null;
    }

    public function getForwardingSecret(): ?string
    {
        if (empty($this->forwarding_secret_encrypted)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->forwarding_secret_encrypted);
        } catch (DecryptException) {
            return null;
        }
    }
}
