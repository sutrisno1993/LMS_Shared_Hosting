<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BACKUP_TABLE = 'admin_curriculum_permission_migration_backups';

    public function up(): void
    {
        $duplicate = DB::table('assignments')
            ->select('id_slot', 'id_kelas', DB::raw('COUNT(*) as duplicate_count'))
            ->whereNotNull('id_slot')
            ->groupBy('id_slot', 'id_kelas')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicate) {
            throw new RuntimeException(
                "Tidak dapat menambah unique assignments(id_slot, id_kelas): slot {$duplicate->id_slot} " .
                "pada kelas {$duplicate->id_kelas} memiliki {$duplicate->duplicate_count} assignment. " .
                'Data tidak diubah; selesaikan duplikasi secara eksplisit sebelum menjalankan migration.'
            );
        }

        $orphanSlot = DB::table('assignments as assignments')
            ->leftJoin('tp_assessment_slots as slots', 'slots.id_slot', '=', 'assignments.id_slot')
            ->whereNotNull('assignments.id_slot')
            ->whereNull('slots.id_slot')
            ->value('assignments.id_slot');

        $orphanTp = DB::table('assignments as assignments')
            ->leftJoin('learning_objectives as objectives', 'objectives.id_tp', '=', 'assignments.id_tp')
            ->whereNotNull('assignments.id_tp')
            ->whereNull('objectives.id_tp')
            ->value('assignments.id_tp');

        if ($orphanSlot !== null || $orphanTp !== null) {
            throw new RuntimeException(
                'Tidak dapat menambah foreign key kurikulum pada assignments karena ditemukan referensi yatim ' .
                '(id_slot=' . ($orphanSlot ?? '-') . ', id_tp=' . ($orphanTp ?? '-') . '). Data tidak diubah.'
            );
        }

        Schema::table('assignments', function (Blueprint $table) {
            $table->unique(['id_slot', 'id_kelas'], 'uq_assignments_slot_class');
            $table->foreign('id_slot', 'fk_assignments_slot')
                ->references('id_slot')->on('tp_assessment_slots')->nullOnDelete();
            $table->foreign('id_tp', 'fk_assignments_tp')
                ->references('id_tp')->on('learning_objectives')->nullOnDelete();
        });

        if (!Schema::hasTable(self::BACKUP_TABLE)) {
            Schema::create(self::BACKUP_TABLE, function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->boolean('previous_can_monitor_curriculum');
            });
        }

        DB::table('users')
            ->where('role', 'ADMIN')
            ->orderBy('id')
            ->get(['id', 'can_monitor_curriculum'])
            ->each(function ($admin): void {
                DB::table(self::BACKUP_TABLE)->updateOrInsert(
                    ['user_id' => $admin->id],
                    ['previous_can_monitor_curriculum' => (bool) $admin->can_monitor_curriculum]
                );
            });

        DB::table('users')
            ->where('role', 'ADMIN')
            ->update(['can_monitor_curriculum' => false]);
    }

    public function down(): void
    {
        if (Schema::hasTable(self::BACKUP_TABLE)) {
            DB::table(self::BACKUP_TABLE)
                ->orderBy('user_id')
                ->get()
                ->each(function ($backup): void {
                    DB::table('users')
                        ->where('id', $backup->user_id)
                        ->update([
                            'can_monitor_curriculum' => (bool) $backup->previous_can_monitor_curriculum,
                        ]);
                });
        }

        Schema::table('assignments', function (Blueprint $table) {
            $table->dropForeign('fk_assignments_slot');
            $table->dropForeign('fk_assignments_tp');
            $table->dropUnique('uq_assignments_slot_class');
        });

        Schema::dropIfExists(self::BACKUP_TABLE);
    }
};
