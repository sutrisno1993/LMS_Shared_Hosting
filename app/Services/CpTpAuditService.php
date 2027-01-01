<?php

namespace App\Services;

use App\Models\CpTpAuditLog;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\User;

class CpTpAuditService
{
    public static function snapshotCp(CurriculumCp $cp): array
    {
        return [
            'kode_cp' => $cp->kode_cp,
            'elemen' => $cp->elemen,
            'judul_cp' => $cp->judul_cp,
            'deskripsi_cp' => $cp->deskripsi_cp,
            'fase' => $cp->fase,
            'is_global' => (bool) ($cp->is_global ?? true),
        ];
    }

    public static function snapshotTp(LearningObjective $tp): array
    {
        return [
            'kode_tp' => $tp->kode_tp,
            'deskripsi_tp' => $tp->deskripsi_tp,
            'kriteria_ketercapaian' => $tp->kriteria_ketercapaian,
            'batas_kktp' => $tp->batas_kktp,
            'target_penilaian_sumatif' => $tp->target_penilaian_sumatif,
            'is_global' => (bool) ($tp->is_global ?? true),
        ];
    }

    public static function record(
        string $entityType,
        int $entityId,
        int $idMapel,
        ?string $kodeItem,
        string $action,
        ?User $actor,
        ?array $before = null,
        ?array $after = null
    ): void {
        if (!$actor) {
            return;
        }

        $actorName = $actor->teacher?->nama_guru ?: $actor->name ?: 'Pengguna';

        CpTpAuditLog::create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'id_mapel' => $idMapel,
            'kode_item' => $kodeItem,
            'action' => $action,
            'actor_user_id' => $actor->id,
            'actor_guru_id' => $actor->id_guru,
            'actor_name' => $actorName,
            'actor_role' => $actor->role ?? 'TEACHER',
            'before_summary' => $before,
            'after_summary' => $after,
            'created_at' => now(),
        ]);
    }
}
