<?php

namespace Database\Seeders;

use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class JakartaConsolidateSubjectsSeeder extends Seeder
{
    public function run(): void
    {
        $produktifDefs = [
            'X' => [
                'AKL' => ['nama' => 'Dasar-Dasar AKL (X)', 'rapor' => 'Dasar-Dasar Akuntansi dan Keuangan Lembaga'],
                'MP' => ['nama' => 'Dasar-Dasar MPLB (X)', 'rapor' => 'Dasar-Dasar Manajemen Perkantoran dan Layanan Bisnis'],
                'TKJ' => ['nama' => 'Dasar-Dasar TJKT (X)', 'rapor' => 'Dasar-Dasar Teknik Jaringan Komputer dan Telekomunikasi'],
            ],
            'XI' => [
                'AK' => ['nama' => 'Konsentrasi Keahlian AK (XI)', 'rapor' => 'Konsentrasi Keahlian Akuntansi'],
                'MP' => ['nama' => 'Konsentrasi Keahlian MPLB (XI)', 'rapor' => 'Konsentrasi Keahlian Manajemen Perkantoran'],
                'TKJ' => ['nama' => 'Konsentrasi Keahlian TKJ (XI)', 'rapor' => 'Konsentrasi Keahlian Teknik Komputer dan Jaringan'],
            ],
            'XII' => [
                'AK' => ['nama' => 'Konsentrasi Keahlian AK (XII)', 'rapor' => 'Konsentrasi Keahlian Akuntansi'],
                'AP' => ['nama' => 'Konsentrasi Keahlian AP (XII)', 'rapor' => 'Konsentrasi Keahlian Administrasi Perkantoran'],
                'TKJ' => ['nama' => 'Konsentrasi Keahlian TKJ (XII)', 'rapor' => 'Konsentrasi Keahlian Teknik Komputer dan Jaringan'],
            ],
        ];

        DB::transaction(function () use ($produktifDefs) {
            // 1. Konsolidasi Mapel Kejuruan/Produktif (1 mapel per tingkat & jurusan, multi-guru di class_subjects)
            $targetMap = [];
            $targetIds = [];

            foreach ($produktifDefs as $tingkat => $jurusans) {
                foreach ($jurusans as $jurusan => $info) {
                    $sub = Subject::updateOrCreate(
                        ['nama_mapel' => $info['nama']],
                        [
                            'nama_resmi_rapor' => $info['rapor'],
                            'kategori_mapel' => 'Kejuruan',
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

            // Pastikan Mapel Pilihan seperti Artificial Intelligence tidak ikut digabung ke Kejuruan
            DB::table('subjects')
                ->where(function ($q) {
                    $q->where('nama_mapel', 'like', '%Artificial Intelligence%')
                      ->orWhere('nama_resmi_rapor', 'like', '%Pilihan%');
                })
                ->update(['kategori_mapel' => 'Pilihan', 'updated_at' => now()]);

            $oldKejuruanIds = DB::table('subjects')
                ->where('kategori_mapel', 'Kejuruan')
                ->whereNotIn('id_mapel', $targetIds)
                ->pluck('id_mapel')
                ->all();

            if (!empty($oldKejuruanIds)) {
                $oldAllocations = DB::table('class_subjects as cs')
                    ->join('classes as c', 'c.id_kelas', '=', 'cs.id_kelas')
                    ->whereIn('cs.id_mapel', $oldKejuruanIds)
                    ->select('cs.*', 'c.tingkat', 'c.jurusan')
                    ->get();

                foreach ($oldAllocations as $cs) {
                    $targetId = $targetMap[$cs->tingkat][$cs->jurusan] ?? null;
                    if (!$targetId) {
                        continue;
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

                DB::table('teacher_subjects')->whereIn('id_mapel', $oldKejuruanIds)->delete();
                DB::table('subjects')->whereIn('id_mapel', $oldKejuruanIds)->update(['is_active' => false, 'updated_at' => now()]);
            }

            // 2. Pisahkan Mapel Umum berdasarkan Tingkat (X, XI, XII)
            $umumSubjects = DB::table('subjects')
                ->where('is_active', true)
                ->where('kategori_mapel', 'Umum')
                ->get();

            foreach ($umumSubjects as $sub) {
                $baseName = trim((string) $sub->nama_mapel);
                $officialName = trim((string) ($sub->nama_resmi_rapor ?: $baseName));

                // Jika sudah punya tingkat spesifik (X / XI), cukup rapikan nama_resmi_rapor
                if (in_array($sub->tingkat, ['X', 'XI', 'XII'], true)) {
                    $newName = str_ends_with($baseName, "({$sub->tingkat})") ? $baseName : "{$baseName} ({$sub->tingkat})";
                    DB::table('subjects')->where('id_mapel', $sub->id_mapel)->update([
                        'nama_mapel' => $newName,
                        'nama_resmi_rapor' => $officialName,
                        'updated_at' => now(),
                    ]);
                    continue;
                }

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

                $allocations = DB::table('class_subjects as cs')
                    ->join('classes as c', 'c.id_kelas', '=', 'cs.id_kelas')
                    ->where('cs.id_mapel', $sub->id_mapel)
                    ->select('cs.*', 'c.tingkat')
                    ->get();

                foreach ($allocations as $cs) {
                    $targetId = $targetByTingkat[$cs->tingkat] ?? reset($targetByTingkat);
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

                DB::table('teacher_subjects')->where('id_mapel', $sub->id_mapel)->delete();
                DB::table('subjects')->where('id_mapel', $sub->id_mapel)->update(['is_active' => false, 'updated_at' => now()]);
            }
        });
    }
}
