<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_grading_configs', function (Blueprint $table) {
            $table->unsignedTinyInteger('bobot_tugas')->default(20)->after('bobot_absensi');
        });
    }

    public function down(): void
    {
        Schema::table('school_grading_configs', function (Blueprint $table) {
            $table->dropColumn('bobot_tugas');
        });
    }
};
