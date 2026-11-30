<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cloudflaresrv_settings') && !Schema::hasColumn('cloudflaresrv_settings', 'adopt_unmanaged')) {
            Schema::table('cloudflaresrv_settings', function (Blueprint $table) {
                $table->boolean('adopt_unmanaged')->default(false)->after('remove_on_suspend');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cloudflaresrv_settings') && Schema::hasColumn('cloudflaresrv_settings', 'adopt_unmanaged')) {
            Schema::table('cloudflaresrv_settings', function (Blueprint $table) {
                $table->dropColumn('adopt_unmanaged');
            });
        }
    }
};
