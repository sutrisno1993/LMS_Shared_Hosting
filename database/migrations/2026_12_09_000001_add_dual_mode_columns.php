<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('app_settings', 'operation_mode')) {
                $table->enum('operation_mode', ['SIMPLE', 'PRO'])->default('PRO')->after('branch_name');
            }
        });

        Schema::table('kbm_sessions', function (Blueprint $table) {
            if (!Schema::hasColumn('kbm_sessions', 'jumlah_jp')) {
                $table->integer('jumlah_jp')->default(1)->after('jam_ke');
            }
            if (!Schema::hasColumn('kbm_sessions', 'mode_sesi')) {
                $table->string('mode_sesi', 20)->default('PRO')->after('jumlah_jp');
            }
        });
    }

    public function down(): void
    {
        Schema::table('kbm_sessions', function (Blueprint $table) {
            $table->dropColumn(['jumlah_jp', 'mode_sesi']);
        });

        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('operation_mode');
        });
    }
};
