<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Curriculum Profiles (Template & Terminologi Kurikulum yang Bisa Diubah di UI)
        if (!Schema::hasTable('curriculum_profiles')) {
            Schema::create('curriculum_profiles', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->json('terminology');
                $table->json('semester_labels')->nullable();
                $table->boolean('is_active')->default(false);
                $table->timestamps();
            });
        }

        // Seed default curriculum profiles
        $merdekaId = DB::table('curriculum_profiles')->where('code', 'MERDEKA')->value('id');
        if (!$merdekaId) {
            $merdekaId = DB::table('curriculum_profiles')->insertGetId([
                'code' => 'MERDEKA',
                'name' => 'Kurikulum Merdeka',
                'description' => 'Struktur CP, ATP, TP, Modul/Bab, Asesmen Formatif & Sumatif (STS/SAS).',
                'terminology' => json_encode([
                    'curriculum_badge' => 'Kurikulum Merdeka',
                    'elemen_label' => 'CP / Elemen',
                    'atp_label' => 'ATP (Alur Tujuan Pembelajaran)',
                    'tp_label' => 'TP (Tujuan Pembelajaran)',
                    'bab_label' => 'Bab / Modul Ajar',
                    'sub_materi_label' => 'Sub-Materi',
                    'aktivitas_label' => 'Aktivitas Pembelajaran',
                    'formatif_label' => 'Formatif',
                    'sumatif_label' => 'Sumatif',
                    'sts_label' => 'Sumatif Tengah Semester (STS)',
                    'sas_label' => 'Sumatif Akhir Semester (SAS)',
                    'sts_short' => 'STS',
                    'sas_short' => 'SAS',
                ]),
                'semester_labels' => json_encode([
                    'GANJIL' => 'Semester Ganjil',
                    'GENAP' => 'Semester Genap',
                ]),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!DB::table('curriculum_profiles')->where('code', 'K13')->exists()) {
            DB::table('curriculum_profiles')->insert([
                'code' => 'K13',
                'name' => 'Kurikulum 2013 (K-13)',
                'description' => 'Struktur KI, Silabus, Kompetensi Dasar (KD), Materi Pokok, Penilaian Harian, PTS & PAS.',
                'terminology' => json_encode([
                    'curriculum_badge' => 'Kurikulum 2013',
                    'elemen_label' => 'Kompetensi Inti (KI)',
                    'atp_label' => 'Silabus / Pemetaan KD',
                    'tp_label' => 'Kompetensi Dasar (KD) / Indikator',
                    'bab_label' => 'Bab / Materi Pokok',
                    'sub_materi_label' => 'Sub-Materi',
                    'aktivitas_label' => 'Kegiatan Pembelajaran',
                    'formatif_label' => 'Penilaian Harian (PH)',
                    'sumatif_label' => 'Penilaian Tengah/Akhir',
                    'sts_label' => 'Penilaian Tengah Semester (PTS)',
                    'sas_label' => 'Penilaian Akhir Semester (PAS)',
                    'sts_short' => 'PTS',
                    'sas_short' => 'PAS',
                ]),
                'semester_labels' => json_encode([
                    'GANJIL' => 'Semester 1 (Ganjil)',
                    'GENAP' => 'Semester 2 (Genap)',
                ]),
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!DB::table('curriculum_profiles')->where('code', 'CUSTOM')->exists()) {
            DB::table('curriculum_profiles')->insert([
                'code' => 'CUSTOM',
                'name' => 'Kurikulum Sekolah / Kustom',
                'description' => 'Profil fleksibel untuk menyesuaikan istilah kurikulum sesuai kebutuhan sekolah.',
                'terminology' => json_encode([
                    'curriculum_badge' => 'Kurikulum Sekolah',
                    'elemen_label' => 'Standar Kompetensi',
                    'atp_label' => 'Alur Pembelajaran',
                    'tp_label' => 'Tujuan / Capaian Unit',
                    'bab_label' => 'Bab / Unit Materi',
                    'sub_materi_label' => 'Sub-Materi',
                    'aktivitas_label' => 'Aktivitas Belajar',
                    'formatif_label' => 'Tugas & Kuis',
                    'sumatif_label' => 'Evaluasi Utama',
                    'sts_label' => 'Ujian Tengah Semester (UTS)',
                    'sas_label' => 'Ujian Akhir Semester (UAS)',
                    'sts_short' => 'UTS',
                    'sas_short' => 'UAS',
                ]),
                'semester_labels' => json_encode([
                    'GANJIL' => 'Semester Ganjil',
                    'GENAP' => 'Semester Genap',
                ]),
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 2. App / School Settings (Terhubung dengan HandleInertiaRequests)
        if (!Schema::hasTable('app_settings')) {
            Schema::create('app_settings', function (Blueprint $table) {
                $table->id();
                $table->string('branch_name')->default('LMS 11 Maret');
                $table->string('school_level')->default('SMK');
                $table->string('academic_year')->default('2026/2027');
                $table->enum('active_semester', ['GANJIL', 'GENAP'])->default('GANJIL');
                $table->integer('default_kkm')->default(75);
                $table->string('student_email_domain')->default('smk11maret.sch.id');
                $table->string('teacher_email_domain')->default('guru.lms.com');
                $table->json('tingkat_options')->nullable();
                $table->json('jurusan_options')->nullable();
                $table->json('kategori_mapel_options')->nullable();
                $table->json('shift_options')->nullable();
                $table->unsignedBigInteger('active_curriculum_id')->nullable();
                $table->string('default_sync_mode', 30)->default('MERGE_SAFE');
                $table->timestamp('last_sitab_sync_at')->nullable();
                $table->json('last_sitab_sync_summary')->nullable();
                $table->timestamps();
            });
        } else {
            Schema::table('app_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('app_settings', 'school_level')) {
                    $table->string('school_level')->default('SMK');
                }
                if (!Schema::hasColumn('app_settings', 'academic_year')) {
                    $table->string('academic_year')->default('2026/2027');
                }
                if (!Schema::hasColumn('app_settings', 'active_semester')) {
                    $table->enum('active_semester', ['GANJIL', 'GENAP'])->default('GANJIL');
                }
                if (!Schema::hasColumn('app_settings', 'default_kkm')) {
                    $table->integer('default_kkm')->default(75);
                }
                if (!Schema::hasColumn('app_settings', 'student_email_domain')) {
                    $table->string('student_email_domain')->default('smk11maret.sch.id');
                }
                if (!Schema::hasColumn('app_settings', 'teacher_email_domain')) {
                    $table->string('teacher_email_domain')->default('guru.lms.com');
                }
                if (!Schema::hasColumn('app_settings', 'tingkat_options')) {
                    $table->json('tingkat_options')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'jurusan_options')) {
                    $table->json('jurusan_options')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'kategori_mapel_options')) {
                    $table->json('kategori_mapel_options')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'shift_options')) {
                    $table->json('shift_options')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'active_curriculum_id')) {
                    $table->unsignedBigInteger('active_curriculum_id')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'default_sync_mode')) {
                    $table->string('default_sync_mode', 30)->default('MERGE_SAFE');
                }
                if (!Schema::hasColumn('app_settings', 'last_sitab_sync_at')) {
                    $table->timestamp('last_sitab_sync_at')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'last_sitab_sync_summary')) {
                    $table->json('last_sitab_sync_summary')->nullable();
                }
            });
        }

        // Seed default row in app_settings if empty, inferring options from existing classes/subjects if available
        if (DB::table('app_settings')->count() === 0) {
            $existingTingkat = DB::table('classes')->whereNotNull('tingkat')->distinct()->pluck('tingkat')->filter()->values()->toArray();
            $existingJurusan = DB::table('classes')->whereNotNull('jurusan')->distinct()->pluck('jurusan')->filter()->values()->toArray();
            $existingKategori = DB::table('subjects')->whereNotNull('kategori_mapel')->distinct()->pluck('kategori_mapel')->filter()->values()->toArray();

            DB::table('app_settings')->insert([
                'branch_name' => 'LMS 11 Maret',
                'school_level' => 'SMK',
                'academic_year' => '2026/2027',
                'active_semester' => 'GANJIL',
                'default_kkm' => 75,
                'student_email_domain' => 'smk11maret.sch.id',
                'teacher_email_domain' => 'guru.lms.com',
                'tingkat_options' => json_encode(!empty($existingTingkat) ? $existingTingkat : ['X', 'XI', 'XII']),
                'jurusan_options' => json_encode(!empty($existingJurusan) ? $existingJurusan : ['UMUM', 'TJKT', 'PPLG', 'AKL', 'MPLB']),
                'kategori_mapel_options' => json_encode(!empty($existingKategori) ? $existingKategori : ['Umum', 'Kejuruan', 'Muatan Lokal', 'Pilihan']),
                'shift_options' => json_encode(['PAGI', 'SIANG']),
                'active_curriculum_id' => $merdekaId,
                'default_sync_mode' => 'MERGE_SAFE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('curriculum_profiles');
    }
};
