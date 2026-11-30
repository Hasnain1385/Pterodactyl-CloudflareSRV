<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('cloudflaresrv_settings')) {
            return;
        }

        Schema::table('cloudflaresrv_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('cloudflaresrv_settings', 'github_repo')) {
                $table->string('github_repo', 160)->default('Hasnain1385/Pterodactyl-CloudflareSRV')->after('reserved_subdomains');
            }
            if (!Schema::hasColumn('cloudflaresrv_settings', 'auto_update')) {
                $table->boolean('auto_update')->default(false)->after('github_repo');
            }
            if (!Schema::hasColumn('cloudflaresrv_settings', 'last_known_version')) {
                $table->string('last_known_version', 32)->nullable()->after('auto_update');
            }
            if (!Schema::hasColumn('cloudflaresrv_settings', 'last_update_check_at')) {
                $table->timestamp('last_update_check_at')->nullable()->after('last_known_version');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('cloudflaresrv_settings')) {
            return;
        }

        Schema::table('cloudflaresrv_settings', function (Blueprint $table) {
            foreach (['last_update_check_at', 'last_known_version', 'auto_update', 'github_repo'] as $column) {
                if (Schema::hasColumn('cloudflaresrv_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
