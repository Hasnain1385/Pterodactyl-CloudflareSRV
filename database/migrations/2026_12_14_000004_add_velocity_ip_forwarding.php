<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cloudflaresrv_velocity_proxies')) {
            Schema::table('cloudflaresrv_velocity_proxies', function (Blueprint $table) {
                if (!Schema::hasColumn('cloudflaresrv_velocity_proxies', 'forwarding_mode')) {
                    $table->string('forwarding_mode', 20)->default('modern')->after('enable_ping_passthrough');
                }
                if (!Schema::hasColumn('cloudflaresrv_velocity_proxies', 'auto_configure_backends')) {
                    $table->boolean('auto_configure_backends')->default(true)->after('forwarding_mode');
                }
                if (!Schema::hasColumn('cloudflaresrv_velocity_proxies', 'forwarding_secret_encrypted')) {
                    $table->text('forwarding_secret_encrypted')->nullable()->after('auto_configure_backends');
                }
                if (!Schema::hasColumn('cloudflaresrv_velocity_proxies', 'wildcard_dns_record_id')) {
                    $table->string('wildcard_dns_record_id', 64)->nullable()->after('forwarding_secret_encrypted');
                }
                if (!Schema::hasColumn('cloudflaresrv_velocity_proxies', 'wildcard_dns_target')) {
                    $table->string('wildcard_dns_target', 255)->nullable()->after('wildcard_dns_record_id');
                }
            });
        }

        if (Schema::hasTable('cloudflaresrv_velocity_entries')) {
            Schema::table('cloudflaresrv_velocity_entries', function (Blueprint $table) {
                if (!Schema::hasColumn('cloudflaresrv_velocity_entries', 'forwarding_hash')) {
                    $table->string('forwarding_hash', 64)->nullable()->after('backend_address');
                }
                if (!Schema::hasColumn('cloudflaresrv_velocity_entries', 'forwarding_status')) {
                    $table->string('forwarding_status', 160)->nullable()->after('forwarding_hash');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cloudflaresrv_velocity_entries')) {
            Schema::table('cloudflaresrv_velocity_entries', function (Blueprint $table) {
                foreach (['forwarding_status', 'forwarding_hash'] as $column) {
                    if (Schema::hasColumn('cloudflaresrv_velocity_entries', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('cloudflaresrv_velocity_proxies')) {
            Schema::table('cloudflaresrv_velocity_proxies', function (Blueprint $table) {
                foreach (['wildcard_dns_target', 'wildcard_dns_record_id', 'forwarding_secret_encrypted', 'auto_configure_backends', 'forwarding_mode'] as $column) {
                    if (Schema::hasColumn('cloudflaresrv_velocity_proxies', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
