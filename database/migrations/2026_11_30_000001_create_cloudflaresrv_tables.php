<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('cloudflaresrv_settings')) {
            Schema::create('cloudflaresrv_settings', function (Blueprint $table) {
                $table->id();
                $table->boolean('enabled')->default(false);
                $table->text('api_token_encrypted')->nullable();
                $table->string('zone_id', 64)->nullable();
                $table->string('base_domain', 255)->nullable();
                $table->string('default_service', 32)->default('_minecraft');
                $table->string('default_protocol', 16)->default('_tcp');
                $table->unsignedInteger('default_priority')->default(0);
                $table->unsignedInteger('default_weight')->default(0);
                $table->unsignedInteger('ttl')->default(120);
                $table->string('target_mode', 40)->default('allocation_alias_then_node');
                $table->string('global_target', 255)->nullable();
                $table->string('auto_mode', 32)->default('enabled_eggs');
                $table->boolean('sync_on_rename')->default(false);
                $table->boolean('remove_on_suspend')->default(false);
                $table->unsignedTinyInteger('min_subdomain_length')->default(3);
                $table->unsignedTinyInteger('max_subdomain_length')->default(32);
                $table->text('reserved_subdomains')->nullable();
                $table->timestamps();
            });

            DB::table('cloudflaresrv_settings')->insert([
                'enabled' => false,
                'default_service' => '_minecraft',
                'default_protocol' => '_tcp',
                'default_priority' => 0,
                'default_weight' => 0,
                'ttl' => 120,
                'target_mode' => 'allocation_alias_then_node',
                'auto_mode' => 'enabled_eggs',
                'sync_on_rename' => false,
                'remove_on_suspend' => false,
                'min_subdomain_length' => 3,
                'max_subdomain_length' => 32,
                'reserved_subdomains' => 'www,mail,webmail,smtp,imap,pop,ns1,ns2,dns,panel,play,node,onboard,api,admin,ftp,sftp,ssh,cdn,proxy,localhost,status,billing',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!Schema::hasTable('cloudflaresrv_egg_configs')) {
            Schema::create('cloudflaresrv_egg_configs', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('egg_id')->unique();
                $table->boolean('enabled')->default(true);
                $table->string('service', 32)->default('_minecraft');
                $table->string('protocol', 16)->default('_tcp');
                $table->timestamps();

                $table->foreign('egg_id')->references('id')->on('eggs')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('cloudflaresrv_node_configs')) {
            Schema::create('cloudflaresrv_node_configs', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('node_id')->unique();
                $table->string('target_override', 255)->nullable();
                $table->timestamps();

                $table->foreign('node_id')->references('id')->on('nodes')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('cloudflaresrv_records')) {
            Schema::create('cloudflaresrv_records', function (Blueprint $table) {
                $table->id();
                // Intentionally not FK-cascaded so scheduled reconciliation can clean up Cloudflare
                // even if a server row is deleted outside normal Eloquent events.
                $table->unsignedInteger('server_id')->unique();
                $table->string('server_uuid', 36)->index();
                $table->string('subdomain', 63);
                $table->string('domain', 255);
                $table->string('service', 32);
                $table->string('protocol', 16);
                $table->string('fqdn', 255)->index();
                $table->string('target', 255);
                $table->unsignedInteger('port');
                $table->unsignedInteger('priority')->default(0);
                $table->unsignedInteger('weight')->default(0);
                $table->string('cf_record_id', 64)->nullable()->index();
                $table->boolean('is_custom')->default(false);
                $table->text('last_error')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();

                $table->index(['domain', 'subdomain', 'service', 'protocol'], 'cfsrv_domain_sub_srv_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cloudflaresrv_records');
        Schema::dropIfExists('cloudflaresrv_node_configs');
        Schema::dropIfExists('cloudflaresrv_egg_configs');
        Schema::dropIfExists('cloudflaresrv_settings');
    }
};
