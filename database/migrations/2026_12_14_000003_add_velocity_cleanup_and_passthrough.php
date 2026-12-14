<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cloudflaresrv_velocity_proxies')) {
            Schema::table('cloudflaresrv_velocity_proxies', function (Blueprint $table) {
                if (!Schema::hasColumn('cloudflaresrv_velocity_proxies', 'clean_placeholders')) {
                    $table->boolean('clean_placeholders')->default(true)->after('route_dns_through_proxy');
                }
                if (!Schema::hasColumn('cloudflaresrv_velocity_proxies', 'enable_ping_passthrough')) {
                    $table->boolean('enable_ping_passthrough')->default(true)->after('clean_placeholders');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cloudflaresrv_velocity_proxies')) {
            Schema::table('cloudflaresrv_velocity_proxies', function (Blueprint $table) {
                foreach (['enable_ping_passthrough', 'clean_placeholders'] as $column) {
                    if (Schema::hasColumn('cloudflaresrv_velocity_proxies', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
