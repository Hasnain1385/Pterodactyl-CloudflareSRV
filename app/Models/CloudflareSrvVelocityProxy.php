<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pterodactyl\Models\Server;

class CloudflareSrvVelocityProxy extends Model
{
    protected $table = 'cloudflaresrv_velocity_proxies';

    protected $fillable = [
        'name',
        'enabled',
        'server_id',
        'config_path',
        'reload_command',
        'auto_reload',
        'route_dns_through_proxy',
        'clean_placeholders',
        'enable_ping_passthrough',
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
}
