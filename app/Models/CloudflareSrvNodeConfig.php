<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Node;

class CloudflareSrvNodeConfig extends Model
{
    protected $table = 'cloudflaresrv_node_configs';

    protected $fillable = [
        'node_id',
        'target_override',
        'public_ip',
        'public_dns_record_id',
        'public_dns_hostname',
        'local_ip_override',
    ];

    protected $casts = [
        'node_id' => 'integer',
    ];

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class, 'node_id');
    }
}
