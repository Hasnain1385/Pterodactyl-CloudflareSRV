<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cloudflaresrv_velocity_proxies') && !Schema::hasColumn('cloudflaresrv_velocity_proxies', 'proxy_target')) {
            Schema::table('cloudflaresrv_velocity_proxies', function (Blueprint $table) {
                $table->string('proxy_target', 255)->nullable()->after('server_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cloudflaresrv_velocity_proxies') && Schema::hasColumn('cloudflaresrv_velocity_proxies', 'proxy_target')) {
            Schema::table('cloudflaresrv_velocity_proxies', function (Blueprint $table) {
                $table->dropColumn('proxy_target');
            });
        }
    }
};
