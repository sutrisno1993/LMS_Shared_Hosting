<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('app_settings', 'require_student_qr_validation')) {
                $table->boolean('require_student_qr_validation')->default(true)->after('operation_mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            if (Schema::hasColumn('app_settings', 'require_student_qr_validation')) {
                $table->dropColumn('require_student_qr_validation');
            }
        });
    }
};
