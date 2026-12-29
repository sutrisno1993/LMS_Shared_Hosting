<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('student_disciplines')) {
            return;
        }

        Schema::table('student_disciplines', function (Blueprint $table) {
            if (!Schema::hasColumn('student_disciplines', 'external_ref')) {
                $table->string('external_ref', 100)->nullable()->unique()->after('id');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('student_disciplines') || !Schema::hasColumn('student_disciplines', 'external_ref')) {
            return;
        }

        Schema::table('student_disciplines', function (Blueprint $table) {
            $table->dropUnique(['external_ref']);
            $table->dropColumn('external_ref');
        });
    }
};
