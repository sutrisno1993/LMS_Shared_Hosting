<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            foreach (['pts_input_start', 'pts_input_end', 'pas_input_start', 'pas_input_end'] as $col) {
                if (!Schema::hasColumn('app_settings', $col)) {
                    $table->date($col)->nullable()->after('kelas_xii_end_date');
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            foreach (['pts_input_start', 'pts_input_end', 'pas_input_start', 'pas_input_end'] as $col) {
                if (Schema::hasColumn('app_settings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
