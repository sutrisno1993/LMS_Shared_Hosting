<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_settings') && !Schema::hasColumn('app_settings', 'global_cp_tp_start_date')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->date('global_cp_tp_start_date')->nullable()->after('allow_global_cp_tp_edit');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('app_settings') && Schema::hasColumn('app_settings', 'global_cp_tp_start_date')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->dropColumn('global_cp_tp_start_date');
            });
        }
    }
};
