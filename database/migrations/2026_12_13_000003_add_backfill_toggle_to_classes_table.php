<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            if (!Schema::hasColumn('classes', 'allow_student_backfill_attendance')) {
                $table->boolean('allow_student_backfill_attendance')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            if (Schema::hasColumn('classes', 'allow_student_backfill_attendance')) {
                $table->dropColumn('allow_student_backfill_attendance');
            }
        });
    }
};
