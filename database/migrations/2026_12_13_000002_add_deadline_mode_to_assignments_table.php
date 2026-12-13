<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            if (!Schema::hasColumn('assignments', 'deadline_mode')) {
                $table->string('deadline_mode', 20)->default('TANPA_BATAS'); // HARI_INI | TANGGAL | TANPA_BATAS
            }
            if (!Schema::hasColumn('assignments', 'allow_late_submit')) {
                $table->boolean('allow_late_submit')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('assignments', 'deadline_mode')) {
                $drop[] = 'deadline_mode';
            }
            if (Schema::hasColumn('assignments', 'allow_late_submit')) {
                $drop[] = 'allow_late_submit';
            }
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
