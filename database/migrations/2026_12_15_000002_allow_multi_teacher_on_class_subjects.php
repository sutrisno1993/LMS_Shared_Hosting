<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('class_subjects')) {
            return;
        }

        Schema::table('class_subjects', function (Blueprint $table) {
            if (!Schema::hasIndex('class_subjects', 'class_subjects_id_kelas_index')) {
                $table->index('id_kelas', 'class_subjects_id_kelas_index');
            }
            if (!Schema::hasIndex('class_subjects', 'class_subjects_id_mapel_index')) {
                $table->index('id_mapel', 'class_subjects_id_mapel_index');
            }
        });

        Schema::table('class_subjects', function (Blueprint $table) {
            if (Schema::hasIndex('class_subjects', 'class_subjects_id_kelas_id_mapel_unique')) {
                $table->dropUnique('class_subjects_id_kelas_id_mapel_unique');
            }
        });

        Schema::table('class_subjects', function (Blueprint $table) {
            if (!Schema::hasIndex('class_subjects', 'class_subjects_kelas_mapel_guru_unique')) {
                $table->unique(['id_kelas', 'id_mapel', 'id_guru_mutlak'], 'class_subjects_kelas_mapel_guru_unique');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('class_subjects')) {
            return;
        }

        Schema::table('class_subjects', function (Blueprint $table) {
            if (Schema::hasIndex('class_subjects', 'class_subjects_kelas_mapel_guru_unique')) {
                $table->dropUnique('class_subjects_kelas_mapel_guru_unique');
            }
            if (!Schema::hasIndex('class_subjects', 'class_subjects_id_kelas_id_mapel_unique')) {
                $table->unique(['id_kelas', 'id_mapel'], 'class_subjects_id_kelas_id_mapel_unique');
            }
        });
    }
};
