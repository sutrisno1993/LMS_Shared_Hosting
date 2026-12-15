<?php

namespace Database\Seeders;

use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SplitGeneralSubjectsByTingkatSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $subjects = DB::table('subjects')
                ->where('is_active', true)
                ->where('kategori_mapel', '<>', 'PRODUKTIF')
                ->whereNull('tingkat')
                ->get();

            foreach ($subjects as $sub) {
                $tingkats = DB::table('class_subjects as cs')
                    ->join('classes as c', 'c.id_kelas', '=', 'cs.id_kelas')
                    ->where('cs.id_mapel', $sub->id_mapel)
                    ->whereNotNull('c.tingkat')
                    ->distinct()
                    ->orderBy('c.tingkat')
                    ->pluck('c.tingkat')
                    ->all();

                if (empty($tingkats)) {
                    continue;
                }

                $baseName = trim((string) $sub->nama_mapel);
                $officialName = trim((string) ($sub->nama_resmi_rapor ?: $baseName));

                // Jika hanya dipakai di 1 tingkat (misal Informatika -> X), cukup update langsung
                if (count($tingkats) === 1) {
                    $onlyTingkat = $tingkats[0];
                    $newName = str_ends_with($baseName, "({$onlyTingkat})") ? $baseName : "{$baseName} ({$onlyTingkat})";
                    DB::table('subjects')
                        ->where('id_mapel', $sub->id_mapel)
                        ->update([
                            'nama_mapel' => $newName,
                            'nama_resmi_rapor' => $officialName,
                            'tingkat' => $onlyTingkat,
                            'updated_at' => now(),
                        ]);
                    continue;
                }

                // Jika dipakai di beberapa tingkat (X, XI, XII), pecah per tingkat
                $targetByTingkat = [];
                foreach ($tingkats as $t) {
                    $newName = "{$baseName} ({$t})";
                    $newSub = Subject::updateOrCreate(
                        ['nama_mapel' => $newName],
                        [
                            'nama_resmi_rapor' => $officialName,
                            'kategori_mapel' => $sub->kategori_mapel,
                            'tingkat' => $t,
                            'jurusan' => $sub->jurusan,
                            'kkm' => $sub->kkm ?? 75,
                            'source' => $sub->source ?? 'MANUAL',
                            'is_active' => true,
                        ]
                    );
                    $targetByTingkat[$t] = (int) $newSub->id_mapel;
                }

                $fallbackTargetId = reset($targetByTingkat);

                // Pindahkan class_subjects & timetable sesuai tingkat kelas
                $allocations = DB::table('class_subjects as cs')
                    ->join('classes as c', 'c.id_kelas', '=', 'cs.id_kelas')
                    ->where('cs.id_mapel', $sub->id_mapel)
                    ->select('cs.*', 'c.tingkat')
                    ->get();

                foreach ($allocations as $cs) {
                    $targetId = $targetByTingkat[$cs->tingkat] ?? $fallbackTargetId;
                    $existing = DB::table('class_subjects')
                        ->where('id_kelas', $cs->id_kelas)
                        ->where('id_mapel', $targetId)
                        ->first();

                    if ($existing) {
                        $targetCsId = (int) $existing->id_class_subject;
                    } else {
                        $targetCsId = (int) DB::table('class_subjects')->insertGetId([
                            'id_kelas' => $cs->id_kelas,
                            'id_mapel' => $targetId,
                            'durasi_jp' => (int) $cs->durasi_jp,
                            'id_guru_mutlak' => $cs->id_guru_mutlak,
                            'source' => $cs->source ?? 'MANUAL',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    if (Schema::hasTable('timetable')) {
                        DB::table('timetable')
                            ->where('id_class_subject', $cs->id_class_subject)
                            ->update(['id_class_subject' => $targetCsId]);
                    }

                    if ($cs->id_guru_mutlak) {
                        DB::table('teacher_subjects')->updateOrInsert(
                            ['id_guru' => $cs->id_guru_mutlak, 'id_mapel' => $targetId],
                            ['source' => 'MANUAL', 'updated_at' => now(), 'created_at' => now()]
                        );
                    }

                    DB::table('class_subjects')->where('id_class_subject', $cs->id_class_subject)->delete();
                }

                // Pindahkan assignments, assessments, kbm_sessions sesuai tingkat kelas
                foreach (['assignments' => 'id_tugas', 'assessments' => 'id_assessment', 'kbm_sessions' => 'id'] as $tbl => $pk) {
                    if (!Schema::hasTable($tbl) || !Schema::hasColumn($tbl, 'id_mapel')) {
                        continue;
                    }
                    $rows = DB::table($tbl)->where('id_mapel', $sub->id_mapel)->get();
                    foreach ($rows as $row) {
                        $cls = isset($row->id_kelas) ? DB::table('classes')->where('id_kelas', $row->id_kelas)->first() : null;
                        $tId = ($cls && isset($targetByTingkat[$cls->tingkat])) ? $targetByTingkat[$cls->tingkat] : $fallbackTargetId;
                        DB::table($tbl)->where($pk, $row->$pk)->update(['id_mapel' => $tId]);
                    }
                }

                // Pindahkan CP, TP, Bab, Bank Soal ke fallback target (atau sesuai guru)
                DB::table('curriculum_cps')->where('id_mapel', $sub->id_mapel)->update(['id_mapel' => $fallbackTargetId]);
                DB::table('learning_objectives')->where('id_mapel', $sub->id_mapel)->update(['id_mapel' => $fallbackTargetId]);
                DB::table('babs')->where('id_mapel', $sub->id_mapel)->update(['id_mapel' => $fallbackTargetId]);
                DB::table('question_banks')->where('id_mapel', $sub->id_mapel)->update(['id_mapel' => $fallbackTargetId]);

                // Nonaktifkan mapel umum induk lama
                DB::table('teacher_subjects')->where('id_mapel', $sub->id_mapel)->delete();
                DB::table('subjects')->where('id_mapel', $sub->id_mapel)->update(['is_active' => false, 'updated_at' => now()]);
            }
        });
    }
}
