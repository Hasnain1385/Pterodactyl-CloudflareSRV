<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;

class CloudflareSrvVelocityEntry extends Model
{
    protected $table = 'cloudflaresrv_velocity_entries';

    protected $fillable = [
        'proxy_id',
        'server_id',
        'velocity_key',
        'forced_host',
        'backend_address',
        'forwarding_hash',
        'forwarding_status',
        'last_synced_at',
        'last_error',
    ];

    protected $casts = [
        'proxy_id' => 'integer',
        'server_id' => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function proxy(): BelongsTo
    {
        return $this->belongsTo(CloudflareSrvVelocityProxy::class, 'proxy_id');
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }
}
