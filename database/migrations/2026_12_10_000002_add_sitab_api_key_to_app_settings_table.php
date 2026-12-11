<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_settings') && !Schema::hasColumn('app_settings', 'sitab_api_key')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->string('sitab_api_key', 255)->nullable()->after('default_sync_mode');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('app_settings') && Schema::hasColumn('app_settings', 'sitab_api_key')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->dropColumn('sitab_api_key');
            });
        }
    }
};
