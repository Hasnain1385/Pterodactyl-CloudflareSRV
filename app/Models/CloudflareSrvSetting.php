<?php

namespace Pterodactyl\BlueprintFramework\Extensions\cloudflaresrv\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class CloudflareSrvSetting extends Model
{
    public const TARGET_MODE_ALLOCATION_ALIAS_THEN_NODE = 'allocation_alias_then_node';
    public const TARGET_MODE_NODE_FQDN = 'node_fqdn';
    public const TARGET_MODE_GLOBAL_CUSTOM = 'global_custom';

    public const AUTO_MODE_ENABLED_EGGS = 'enabled_eggs';
    public const AUTO_MODE_ALL_EGGS = 'all_eggs';

    protected $table = 'cloudflaresrv_settings';

    protected $fillable = [
        'enabled',
        'api_token_encrypted',
        'zone_id',
        'base_domain',
        'default_service',
        'default_protocol',
        'default_priority',
        'default_weight',
        'ttl',
        'target_mode',
        'global_target',
        'auto_mode',
        'sync_on_rename',
        'remove_on_suspend',
        'adopt_unmanaged',
        'min_subdomain_length',
        'max_subdomain_length',
        'reserved_subdomains',
        'github_repo',
        'auto_update',
        'last_known_version',
        'last_update_check_at',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'default_priority' => 'integer',
        'default_weight' => 'integer',
        'ttl' => 'integer',
        'sync_on_rename' => 'boolean',
        'remove_on_suspend' => 'boolean',
        'adopt_unmanaged' => 'boolean',
        'min_subdomain_length' => 'integer',
        'max_subdomain_length' => 'integer',
        'auto_update' => 'boolean',
        'last_update_check_at' => 'datetime',
    ];

    /**
     * Retrieve the singleton settings row, creating defaults if missing.
     */
    public static function current(): self
    {
        $row = static::query()->first();
        if ($row) {
            return $row;
        }

        return static::query()->create([
            'enabled' => false,
            'default_service' => '_minecraft',
            'default_protocol' => '_tcp',
            'default_priority' => 0,
            'default_weight' => 0,
            'ttl' => 120,
            'target_mode' => self::TARGET_MODE_ALLOCATION_ALIAS_THEN_NODE,
            'auto_mode' => self::AUTO_MODE_ENABLED_EGGS,
            'sync_on_rename' => false,
            'remove_on_suspend' => false,
            'adopt_unmanaged' => false,
            'min_subdomain_length' => 3,
            'max_subdomain_length' => 32,
            'reserved_subdomains' => 'www,mail,webmail,smtp,imap,pop,ns1,ns2,dns,panel,play,node,onboard,api,admin,ftp,sftp,ssh,cdn,proxy,localhost,status,billing',
            'github_repo' => 'Hasnain1385/Pterodactyl-CloudflareSRV',
            'auto_update' => false,
        ]);
    }

    /**
     * Store a new encrypted Cloudflare API token.
     */
    public function setApiToken(string $plainToken): void
    {
        $this->api_token_encrypted = Crypt::encryptString(trim($plainToken));
    }

    /**
     * Decrypt and return the stored Cloudflare API token, or null if unset/corrupted.
     */
    public function getApiToken(): ?string
    {
        if (empty($this->api_token_encrypted)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->api_token_encrypted);
        } catch (DecryptException) {
            return null;
        }
    }

    public function hasApiToken(): bool
    {
        return !empty($this->api_token_encrypted);
    }

    public function isConfigured(): bool
    {
        return $this->enabled
            && !empty($this->zone_id)
            && !empty($this->base_domain)
            && !empty($this->getApiToken());
    }

    /**
     * @return string[]
     */
    public function reservedList(): array
    {
        if (empty($this->reserved_subdomains)) {
            return [];
        }

        $items = array_map(
            static fn (string $v): string => strtolower(trim($v)),
            explode(',', $this->reserved_subdomains)
        );

        return array_values(array_filter(array_unique($items)));
    }
}
