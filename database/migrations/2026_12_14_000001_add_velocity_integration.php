<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cloudflaresrv_node_configs')) {
            Schema::table('cloudflaresrv_node_configs', function (Blueprint $table) {
                if (!Schema::hasColumn('cloudflaresrv_node_configs', 'public_ip')) {
                    $table->string('public_ip', 255)->nullable()->after('target_override');
                }
                if (!Schema::hasColumn('cloudflaresrv_node_configs', 'public_dns_record_id')) {
                    $table->string('public_dns_record_id', 64)->nullable()->after('public_ip');
                }
                if (!Schema::hasColumn('cloudflaresrv_node_configs', 'public_dns_hostname')) {
                    $table->string('public_dns_hostname', 255)->nullable()->after('public_dns_record_id');
                }
                if (!Schema::hasColumn('cloudflaresrv_node_configs', 'local_ip_override')) {
                    $table->string('local_ip_override', 64)->nullable()->after('public_dns_hostname');
                }
            });
        }

        if (Schema::hasTable('cloudflaresrv_egg_configs')) {
            Schema::table('cloudflaresrv_egg_configs', function (Blueprint $table) {
                if (!Schema::hasColumn('cloudflaresrv_egg_configs', 'velocity_enabled')) {
                    $table->boolean('velocity_enabled')->default(true)->after('protocol');
                }
            });
        }

        if (!Schema::hasTable('cloudflaresrv_velocity_proxies')) {
            Schema::create('cloudflaresrv_velocity_proxies', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->boolean('enabled')->default(true);
                $table->unsignedInteger('server_id')->unique();
                $table->string('config_path', 255)->default('velocity.toml');
                $table->string('reload_command', 255)->default('velocity reload');
                $table->boolean('auto_reload')->default(true);
                $table->boolean('route_dns_through_proxy')->default(false);
                $table->json('node_ids_json')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();

                $table->foreign('server_id')->references('id')->on('servers')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('cloudflaresrv_velocity_entries')) {
            Schema::create('cloudflaresrv_velocity_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('proxy_id')
                    ->constrained('cloudflaresrv_velocity_proxies')
                    ->onDelete('cascade');
                // Intentionally not FK-cascaded so scheduled reconciliation can remove
                // stale entries from velocity.toml even if a server row is deleted outside Eloquent.
                $table->unsignedInteger('server_id')->index();
                $table->string('velocity_key', 80);
                $table->string('forced_host', 255);
                $table->string('backend_address', 128);
                $table->timestamp('last_synced_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();

                $table->unique(['proxy_id', 'server_id'], 'cfsrv_vel_proxy_server_uq');
                $table->index(['proxy_id', 'velocity_key'], 'cfsrv_vel_proxy_key_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cloudflaresrv_velocity_entries');
        Schema::dropIfExists('cloudflaresrv_velocity_proxies');

        if (Schema::hasTable('cloudflaresrv_egg_configs') && Schema::hasColumn('cloudflaresrv_egg_configs', 'velocity_enabled')) {
            Schema::table('cloudflaresrv_egg_configs', function (Blueprint $table) {
                $table->dropColumn('velocity_enabled');
            });
        }

        if (Schema::hasTable('cloudflaresrv_node_configs')) {
            Schema::table('cloudflaresrv_node_configs', function (Blueprint $table) {
                foreach (['local_ip_override', 'public_dns_hostname', 'public_dns_record_id', 'public_ip'] as $column) {
                    if (Schema::hasColumn('cloudflaresrv_node_configs', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
