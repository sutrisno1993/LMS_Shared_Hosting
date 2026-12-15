<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_settings')) {
            Schema::table('app_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('app_settings', 'allow_global_cp_tp_edit')) {
                    $table->boolean('allow_global_cp_tp_edit')->default(false)->after('operation_mode');
                }
                if (!Schema::hasColumn('app_settings', 'global_cp_tp_deadline')) {
                    $table->date('global_cp_tp_deadline')->nullable()->after('allow_global_cp_tp_edit');
                }
                if (!Schema::hasColumn('app_settings', 'simple_mode')) {
                    $table->boolean('simple_mode')->default(false)->after('global_cp_tp_deadline');
                }
            });
        }

        if (Schema::hasTable('subjects')) {
            Schema::table('subjects', function (Blueprint $table) {
                if (!Schema::hasColumn('subjects', 'cp_fase_umum')) {
                    $table->text('cp_fase_umum')->nullable()->after('nama_resmi_rapor');
                }
                if (!Schema::hasColumn('subjects', 'grup_rapor_produktif')) {
                    $table->string('grup_rapor_produktif', 150)->nullable()->after('cp_fase_umum');
                }
            });
        }

        if (Schema::hasTable('curriculum_cps')) {
            Schema::table('curriculum_cps', function (Blueprint $table) {
                if (!Schema::hasColumn('curriculum_cps', 'elemen')) {
                    $table->string('elemen', 150)->nullable()->after('fase');
                }
                if (!Schema::hasColumn('curriculum_cps', 'is_global')) {
                    $table->boolean('is_global')->default(true)->after('status');
                }
                if (!Schema::hasColumn('curriculum_cps', 'updated_by')) {
                    $table->unsignedBigInteger('updated_by')->nullable()->after('is_global');
                }
            });
        }

        if (Schema::hasTable('learning_objectives')) {
            Schema::table('learning_objectives', function (Blueprint $table) {
                if (!Schema::hasColumn('learning_objectives', 'is_global')) {
                    $table->boolean('is_global')->default(true)->after('status_tp');
                }
                if (!Schema::hasColumn('learning_objectives', 'updated_by')) {
                    $table->unsignedBigInteger('updated_by')->nullable()->after('is_global');
                }
            });
        }

        if (Schema::hasTable('cp_materials')) {
            Schema::table('cp_materials', function (Blueprint $table) {
                if (!Schema::hasColumn('cp_materials', 'id_guru')) {
                    $table->unsignedBigInteger('id_guru')->nullable()->index()->after('id_cp');
                }
                if (!Schema::hasColumn('cp_materials', 'id_kelas')) {
                    $table->unsignedBigInteger('id_kelas')->nullable()->index()->after('id_guru');
                }
            });
        }

        if (Schema::hasTable('assignments')) {
            Schema::table('assignments', function (Blueprint $table) {
                if (!Schema::hasColumn('assignments', 'wajib_tuntas_kkm')) {
                    $table->boolean('wajib_tuntas_kkm')->default(false)->after('wajib_urut');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('assignments')) {
            Schema::table('assignments', function (Blueprint $table) {
                if (Schema::hasColumn('assignments', 'wajib_tuntas_kkm')) {
                    $table->dropColumn('wajib_tuntas_kkm');
                }
            });
        }

        if (Schema::hasTable('cp_materials')) {
            Schema::table('cp_materials', function (Blueprint $table) {
                foreach (['id_kelas', 'id_guru'] as $col) {
                    if (Schema::hasColumn('cp_materials', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('learning_objectives')) {
            Schema::table('learning_objectives', function (Blueprint $table) {
                foreach (['updated_by', 'is_global'] as $col) {
                    if (Schema::hasColumn('learning_objectives', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('curriculum_cps')) {
            Schema::table('curriculum_cps', function (Blueprint $table) {
                foreach (['updated_by', 'is_global', 'elemen'] as $col) {
                    if (Schema::hasColumn('curriculum_cps', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('subjects')) {
            Schema::table('subjects', function (Blueprint $table) {
                foreach (['grup_rapor_produktif', 'cp_fase_umum'] as $col) {
                    if (Schema::hasColumn('subjects', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('app_settings')) {
            Schema::table('app_settings', function (Blueprint $table) {
                foreach (['simple_mode', 'global_cp_tp_deadline', 'allow_global_cp_tp_edit'] as $col) {
                    if (Schema::hasColumn('app_settings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
