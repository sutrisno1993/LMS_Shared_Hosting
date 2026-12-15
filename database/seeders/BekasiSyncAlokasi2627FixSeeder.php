<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BekasiSyncAlokasi2627FixSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            // 1. Pindahkan Matematika XI AKL 1 & XII AKL 1 ke Dela Amelia Putri, S.Pd
            $dela = DB::table('teachers')->where('nama_guru', 'like', 'DELA AMELIA PUTRI%')->first();
            $xiAkl1 = DB::table('classes')->where('nama_kelas', 'XI AKL 1')->first();
            $xiiAkl1 = DB::table('classes')->where('nama_kelas', 'XII AKL 1')->first();
            $matXi = DB::table('subjects')->where('nama_mapel', 'Matematika (XI)')->first();
            $matXii = DB::table('subjects')->where('nama_mapel', 'Matematika (XII)')->first();

            if ($dela) {
                if ($xiAkl1 && $matXi) {
                    DB::table('class_subjects')
                        ->where('id_kelas', $xiAkl1->id_kelas)
                        ->where('id_mapel', $matXi->id_mapel)
                        ->update(['id_guru_mutlak' => $dela->id_guru, 'updated_at' => now()]);

                    DB::table('teacher_subjects')->updateOrInsert(
                        ['id_guru' => $dela->id_guru, 'id_mapel' => $matXi->id_mapel],
                        ['source' => 'MANUAL', 'updated_at' => now(), 'created_at' => now()]
                    );
                }

                if ($xiiAkl1 && $matXii) {
                    DB::table('class_subjects')
                        ->where('id_kelas', $xiiAkl1->id_kelas)
                        ->where('id_mapel', $matXii->id_mapel)
                        ->update(['id_guru_mutlak' => $dela->id_guru, 'updated_at' => now()]);

                    DB::table('teacher_subjects')->updateOrInsert(
                        ['id_guru' => $dela->id_guru, 'id_mapel' => $matXii->id_mapel],
                        ['source' => 'MANUAL', 'updated_at' => now(), 'created_at' => now()]
                    );
                }
            }

            // 2. Gabungkan Etika Profesi (X) ke Dasar-Dasar AKL (X) (PRODUKTIF)
            $etika = DB::table('subjects')->where('nama_mapel', 'like', 'Etika Profesi%')->first();
            $dasarAkl = DB::table('subjects')->where('nama_mapel', 'Dasar-Dasar AKL (X)')->first();

            if ($etika && $dasarAkl) {
                $allocs = DB::table('class_subjects')->where('id_mapel', $etika->id_mapel)->get();
                foreach ($allocs as $cs) {
                    if ($cs->id_guru_mutlak) {
                        $existing = DB::table('class_subjects')
                            ->where('id_kelas', $cs->id_kelas)
                            ->where('id_mapel', $dasarAkl->id_mapel)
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
                                'id_mapel' => $dasarAkl->id_mapel,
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
                            ['id_guru' => $cs->id_guru_mutlak, 'id_mapel' => $dasarAkl->id_mapel],
                            ['source' => 'MANUAL', 'updated_at' => now(), 'created_at' => now()]
                        );
                    }

                    DB::table('class_subjects')->where('id_class_subject', $cs->id_class_subject)->delete();
                }

                DB::table('teacher_subjects')->where('id_mapel', $etika->id_mapel)->delete();
                DB::table('subjects')->where('id_mapel', $etika->id_mapel)->update([
                    'kategori_mapel' => 'PRODUKTIF',
                    'is_active' => false,
                    'updated_at' => now(),
                ]);
            }
        });
    }
}
