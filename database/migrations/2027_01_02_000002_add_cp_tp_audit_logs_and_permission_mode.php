<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_settings')) {
            Schema::table('app_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('app_settings', 'guru_cp_edit_mode')) {
                    $table->string('guru_cp_edit_mode', 30)->default('LOCKED')->after('allow_global_cp_tp_edit');
                }
            });

            // Kompatibilitas mundur: bila sebelumnya allow_global_cp_tp_edit aktif, petakan ke COLLABORATIVE
            DB::table('app_settings')
                ->where('allow_global_cp_tp_edit', true)
                ->where(function ($q) {
                    $q->whereNull('guru_cp_edit_mode')->orWhere('guru_cp_edit_mode', 'LOCKED');
                })
                ->update(['guru_cp_edit_mode' => 'COLLABORATIVE']);
        }

        if (Schema::hasTable('curriculum_cps')) {
            Schema::table('curriculum_cps', function (Blueprint $table) {
                if (!Schema::hasColumn('curriculum_cps', 'created_by_user_id')) {
                    $table->unsignedBigInteger('created_by_user_id')->nullable()->after('id_guru');
                }
                if (!Schema::hasColumn('curriculum_cps', 'updated_by_user_id')) {
                    $table->unsignedBigInteger('updated_by_user_id')->nullable()->after('updated_by');
                }
            });
        }

        if (Schema::hasTable('learning_objectives')) {
            Schema::table('learning_objectives', function (Blueprint $table) {
                if (!Schema::hasColumn('learning_objectives', 'created_by_user_id')) {
                    $table->unsignedBigInteger('created_by_user_id')->nullable()->after('id_guru');
                }
                if (!Schema::hasColumn('learning_objectives', 'updated_by_user_id')) {
                    $table->unsignedBigInteger('updated_by_user_id')->nullable()->after('updated_by');
                }
            });
        }

        if (!Schema::hasTable('cp_tp_audit_logs')) {
            Schema::create('cp_tp_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('entity_type', 10); // CP | TP
                $table->unsignedBigInteger('entity_id')->index();
                $table->unsignedBigInteger('id_mapel')->index();
                $table->string('kode_item', 60)->nullable();
                $table->string('action', 20); // CREATE | UPDATE | DELETE | IMPORT
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->unsignedBigInteger('actor_guru_id')->nullable();
                $table->string('actor_name', 150);
                $table->string('actor_role', 30)->default('TEACHER');
                $table->json('before_summary')->nullable();
                $table->json('after_summary')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cp_tp_audit_logs');
    }
};
