<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Egg;

class CloudflareSrvEggConfig extends Model
{
    protected $table = 'cloudflaresrv_egg_configs';

    protected $fillable = [
        'egg_id',
        'enabled',
        'service',
        'protocol',
        'velocity_enabled',
    ];

    protected $casts = [
        'egg_id' => 'integer',
        'enabled' => 'boolean',
        'velocity_enabled' => 'boolean',
    ];

    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class, 'egg_id');
    }
}
