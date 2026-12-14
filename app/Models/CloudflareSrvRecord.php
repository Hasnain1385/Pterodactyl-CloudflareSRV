<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;

class CloudflareSrvRecord extends Model
{
    protected $table = 'cloudflaresrv_records';

    protected $fillable = [
        'server_id',
        'server_uuid',
        'subdomain',
        'domain',
        'service',
        'protocol',
        'fqdn',
        'target',
        'port',
        'priority',
        'weight',
        'cf_record_id',
        'proxy_host_record_id',
        'is_custom',
        'last_error',
        'last_synced_at',
    ];

    protected $casts = [
        'server_id' => 'integer',
        'port' => 'integer',
        'priority' => 'integer',
        'weight' => 'integer',
        'is_custom' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    /**
     * Clean player-facing join address (e.g. geo-smp.sastahost.qzz.io).
     */
    public function getJoinAddressAttribute(): string
    {
        return $this->subdomain . '.' . $this->domain;
    }
}
