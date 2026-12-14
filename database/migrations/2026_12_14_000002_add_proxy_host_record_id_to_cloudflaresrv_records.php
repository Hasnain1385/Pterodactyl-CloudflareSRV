<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cloudflaresrv_records') && !Schema::hasColumn('cloudflaresrv_records', 'proxy_host_record_id')) {
            Schema::table('cloudflaresrv_records', function (Blueprint $table) {
                $table->string('proxy_host_record_id', 64)->nullable()->after('cf_record_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cloudflaresrv_records') && Schema::hasColumn('cloudflaresrv_records', 'proxy_host_record_id')) {
            Schema::table('cloudflaresrv_records', function (Blueprint $table) {
                $table->dropColumn('proxy_host_record_id');
            });
        }
    }
};
