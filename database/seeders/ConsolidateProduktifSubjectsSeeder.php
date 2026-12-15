<?php

namespace Database\Seeders;

use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConsolidateProduktifSubjectsSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = [
            'X' => [
                'AKL' => ['nama' => 'Dasar-Dasar AKL (X)', 'rapor' => 'Dasar-Dasar Akuntansi dan Keuangan Lembaga'],
                'OTKP' => ['nama' => 'Dasar-Dasar MPLB/OTKP (X)', 'rapor' => 'Dasar-Dasar Manajemen Perkantoran dan Layanan Bisnis'],
                'TBSM' => ['nama' => 'Dasar-Dasar Teknik Otomotif - TBSM (X)', 'rapor' => 'Dasar-Dasar Teknik Otomotif'],
                'TKJ' => ['nama' => 'Dasar-Dasar TJKT (X)', 'rapor' => 'Dasar-Dasar Teknik Jaringan Komputer dan Telekomunikasi'],
                'TKRO' => ['nama' => 'Dasar-Dasar Teknik Otomotif - TKRO (X)', 'rapor' => 'Dasar-Dasar Teknik Otomotif'],
            ],
            'XI' => [
                'AKL' => ['nama' => 'Konsentrasi Keahlian AKL (XI)', 'rapor' => 'Konsentrasi Keahlian Akuntansi'],
                'OTKP' => ['nama' => 'Konsentrasi Keahlian MPLB/OTKP (XI)', 'rapor' => 'Konsentrasi Keahlian Manajemen Perkantoran'],
                'TBSM' => ['nama' => 'Konsentrasi Keahlian TBSM (XI)', 'rapor' => 'Konsentrasi Keahlian Teknik Sepeda Motor'],
                'TKJ' => ['nama' => 'Konsentrasi Keahlian TKJ (XI)', 'rapor' => 'Konsentrasi Keahlian Teknik Komputer dan Jaringan'],
                'TKRO' => ['nama' => 'Konsentrasi Keahlian TKRO (XI)', 'rapor' => 'Konsentrasi Keahlian Teknik Kendaraan Ringan'],
            ],
            'XII' => [
                'AKL' => ['nama' => 'Konsentrasi Keahlian AKL (XII)', 'rapor' => 'Konsentrasi Keahlian Akuntansi'],
                'OTKP' => ['nama' => 'Konsentrasi Keahlian MPLB/OTKP (XII)', 'rapor' => 'Konsentrasi Keahlian Manajemen Perkantoran'],
                'TBSM' => ['nama' => 'Konsentrasi Keahlian TBSM (XII)', 'rapor' => 'Konsentrasi Keahlian Teknik Sepeda Motor'],
                'TKJ' => ['nama' => 'Konsentrasi Keahlian TKJ (XII)', 'rapor' => 'Konsentrasi Keahlian Teknik Komputer dan Jaringan'],
                'TKRO' => ['nama' => 'Konsentrasi Keahlian TKRO (XII)', 'rapor' => 'Konsentrasi Keahlian Teknik Kendaraan Ringan'],
            ],
        ];

        DB::transaction(function () use ($definitions) {
            $targetMap = []; // [$tingkat][$jurusan] => id_mapel
            $targetIds = [];

            foreach ($definitions as $tingkat => $jurusans) {
                foreach ($jurusans as $jurusan => $info) {
                    $sub = Subject::updateOrCreate(
                        ['nama_mapel' => $info['nama']],
                        [
                            'nama_resmi_rapor' => $info['rapor'],
                            'kategori_mapel' => 'PRODUKTIF',
                            'tingkat' => $tingkat,
                            'jurusan' => $jurusan,
                            'kkm' => 75,
                            'source' => 'MANUAL',
                            'is_active' => true,
                        ]
                    );
                    $targetMap[$tingkat][$jurusan] = (int) $sub->id_mapel;
                    $targetIds[] = (int) $sub->id_mapel;
                }
            }

            $oldProduktifSubjects = DB::table('subjects')
                ->where('kategori_mapel', 'PRODUKTIF')
                ->whereNotIn('id_mapel', $targetIds)
                ->get()
                ->keyBy('id_mapel');

            $oldIds = $oldProduktifSubjects->keys()->all();
            if (empty($oldIds)) {
                return;
            }

            // Catat fallback mapping (old id_mapel -> first target id_mapel dari alokasi kelas)
            $oldToDefaultTarget = [];

            // 1. Konsolidasi class_subjects (multi-guru per kelas + 1 mapel produktif)
            $oldAllocations = DB::table('class_subjects as cs')
                ->join('classes as c', 'c.id_kelas', '=', 'cs.id_kelas')
                ->whereIn('cs.id_mapel', $oldIds)
                ->select('cs.*', 'c.tingkat', 'c.jurusan')
                ->get();

            foreach ($oldAllocations as $cs) {
                $targetId = $targetMap[$cs->tingkat][$cs->jurusan] ?? null;
                if (!$targetId) {
                    continue;
                }

                if (!isset($oldToDefaultTarget[$cs->id_mapel])) {
                    $oldToDefaultTarget[$cs->id_mapel] = $targetId;
                }

                if ($cs->id_guru_mutlak) {
                    $existing = DB::table('class_subjects')
                        ->where('id_kelas', $cs->id_kelas)
                        ->where('id_mapel', $targetId)
                        ->where('id_guru_mutlak', $cs->id_guru_mutlak)
                        ->first();

                    if ($existing) {
                        $targetCsId = (int) $existing->id_class_subject;
                        DB::table('class_subjects')
                            ->where('id_class_subject', $targetCsId)
                            ->update([
                                'durasi_jp' => min(24, (int) $existing->durasi_jp + (int) $cs->durasi_jp),
                                'updated_at' => now(),
                            ]);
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

                    DB::table('teacher_subjects')->updateOrInsert(
                        ['id_guru' => $cs->id_guru_mutlak, 'id_mapel' => $targetId],
                        ['source' => 'MANUAL', 'updated_at' => now(), 'created_at' => now()]
                    );
                }

                DB::table('class_subjects')->where('id_class_subject', $cs->id_class_subject)->delete();
            }

            // 2. Migrasi curriculum_cps, learning_objectives, assignments, babs, assessments, kbm_sessions, timetables
            foreach ($oldIds as $oldId) {
                $fallbackTarget = $oldToDefaultTarget[$oldId] ?? null;
                if (!$fallbackTarget) {
                    continue;
                }
                $oldName = $oldProduktifSubjects[$oldId]->nama_mapel ?? null;

                DB::table('curriculum_cps')
                    ->where('id_mapel', $oldId)
                    ->whereNull('elemen')
                    ->update(['elemen' => $oldName]);

                DB::table('curriculum_cps')
                    ->where('id_mapel', $oldId)
                    ->update(['id_mapel' => $fallbackTarget, 'is_global' => true]);

                DB::table('learning_objectives')
                    ->where('id_mapel', $oldId)
                    ->update(['id_mapel' => $fallbackTarget, 'is_global' => true]);

                // Tabel yang punya id_kelas bisa dipetakan tepat per kelas
                foreach (['assignments', 'assessments', 'kbm_sessions'] as $tbl) {
                    if (!Schema::hasTable($tbl) || !Schema::hasColumn($tbl, 'id_mapel')) {
                        continue;
                    }
                    $rows = DB::table($tbl)->where('id_mapel', $oldId)->get();
                    foreach ($rows as $row) {
                        $cls = isset($row->id_kelas) ? DB::table('classes')->where('id_kelas', $row->id_kelas)->first() : null;
                        $tId = ($cls && isset($targetMap[$cls->tingkat][$cls->jurusan]))
                            ? $targetMap[$cls->tingkat][$cls->jurusan]
                            : $fallbackTarget;
                        $pk = match ($tbl) {
                            'assignments' => 'id_tugas',
                            'assessments' => 'id_assessment',
                            default => 'id',
                        };
                        if (isset($row->$pk)) {
                            DB::table($tbl)->where($pk, $row->$pk)->update(['id_mapel' => $tId]);
                        }
                    }
                }

                DB::table('babs')->where('id_mapel', $oldId)->update(['id_mapel' => $fallbackTarget]);
                DB::table('question_banks')->where('id_mapel', $oldId)->update(['id_mapel' => $fallbackTarget]);
            }

            // 3. Nonaktifkan mapel produktif pecahan lama & hapus relasi teacher_subjects lama
            DB::table('teacher_subjects')->whereIn('id_mapel', $oldIds)->delete();
            DB::table('subjects')->whereIn('id_mapel', $oldIds)->update(['is_active' => false, 'updated_at' => now()]);
        });
    }
}
