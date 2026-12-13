<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Entitas Capaian Pembelajaran (CP) eksplisit
        if (!Schema::hasTable('curriculum_cps')) {
            Schema::create('curriculum_cps', function (Blueprint $table) {
                $table->id('id_cp');
                $table->foreignId('id_guru')->constrained('teachers', 'id_guru')->cascadeOnDelete();
                $table->foreignId('id_mapel')->constrained('subjects', 'id_mapel')->cascadeOnDelete();
                $table->string('academic_year', 20)->default('2026/2027');
                $table->string('semester', 15)->default('GANJIL');
                $table->string('fase', 10)->nullable();
                $table->string('kode_cp', 40);
                $table->string('judul_cp');
                $table->text('deskripsi_cp');
                $table->string('sumber_acuan')->nullable();
                $table->unsignedInteger('urutan')->default(1);
                $table->string('status', 20)->default('AKTIF'); // DRAFT | AKTIF
                $table->unsignedBigInteger('legacy_element_id')->nullable()->index();
                $table->timestamps();

                $table->index(['id_guru', 'id_mapel', 'academic_year', 'semester'], 'idx_cp_guru_mapel_periode');
            });
        }

        // 2. Materi Pembelajaran yang melekat langsung pada CP
        if (!Schema::hasTable('cp_materials')) {
            Schema::create('cp_materials', function (Blueprint $table) {
                $table->id('id_cp_material');
                $table->foreignId('id_cp')->constrained('curriculum_cps', 'id_cp')->cascadeOnDelete();
                $table->string('judul_materi');
                $table->text('ringkasan')->nullable();
                $table->string('tautan_url', 500)->nullable();
                $table->string('file_path')->nullable();
                $table->string('file_name')->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->unsignedInteger('urutan')->default(1);
                $table->timestamps();
            });
        }

        // 3. Perluasan additive pada learning_objectives (TP) agar ID TP lama tetap kompatibel
        Schema::table('learning_objectives', function (Blueprint $table) {
            if (!Schema::hasColumn('learning_objectives', 'id_cp')) {
                $table->unsignedBigInteger('id_cp')->nullable()->index();
            }
            if (!Schema::hasColumn('learning_objectives', 'academic_year')) {
                $table->string('academic_year', 20)->nullable()->default('2026/2027');
            }
            if (!Schema::hasColumn('learning_objectives', 'urutan')) {
                $table->unsignedInteger('urutan')->default(1);
            }
            if (!Schema::hasColumn('learning_objectives', 'kriteria_ketercapaian')) {
                $table->text('kriteria_ketercapaian')->nullable();
            }
            if (!Schema::hasColumn('learning_objectives', 'batas_kktp')) {
                $table->unsignedTinyInteger('batas_kktp')->nullable();
            }
            if (!Schema::hasColumn('learning_objectives', 'target_penilaian_sumatif')) {
                $table->unsignedTinyInteger('target_penilaian_sumatif')->default(1);
            }
            if (!Schema::hasColumn('learning_objectives', 'status_tp')) {
                $table->string('status_tp', 20)->default('AKTIF');
            }
        });

        // 4. Relasi opsional TP <-> Materi CP
        if (!Schema::hasTable('tp_materials')) {
            Schema::create('tp_materials', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_tp')->constrained('learning_objectives', 'id_tp')->cascadeOnDelete();
                $table->foreignId('id_cp_material')->constrained('cp_materials', 'id_cp_material')->cascadeOnDelete();
                $table->unique(['id_tp', 'id_cp_material'], 'uq_tp_cp_material');
            });
        }

        // 5. Template Slot Kegiatan/Penilaian Berurutan per TP (Tugas 1, Tugas 2, Ulangan Harian, Proyek, Praktik)
        if (!Schema::hasTable('tp_assessment_slots')) {
            Schema::create('tp_assessment_slots', function (Blueprint $table) {
                $table->id('id_slot');
                $table->foreignId('id_tp')->constrained('learning_objectives', 'id_tp')->cascadeOnDelete();
                $table->unsignedInteger('urutan')->default(1);
                $table->string('judul');
                $table->text('instruksi')->nullable();
                $table->string('fungsi_asesmen', 20)->default('SUMATIF'); // SUMATIF | FORMATIF
                $table->string('jenis_kegiatan', 30)->default('TUGAS');   // TUGAS | PROJECT | ULANGAN_HARIAN | PRAKTIK
                $table->string('bentuk_bukti', 30)->default('UPLOAD_FILE'); // UPLOAD_FILE | TEKS_TAUTAN | INPUT_GURU | UJIAN_LIVE
                $table->boolean('wajib_urut')->default(true);
                $table->unsignedInteger('max_file_mb')->default(20);
                $table->json('allowed_ext')->nullable();
                $table->timestamps();

                $table->unique(['id_tp', 'urutan'], 'uq_tp_slot_urutan');
            });
        }

        // 6. Perluasan additive pada assignments (instance penugasan/penilaian per kelas)
        Schema::table('assignments', function (Blueprint $table) {
            if (!Schema::hasColumn('assignments', 'id_tp')) {
                $table->unsignedBigInteger('id_tp')->nullable()->index();
            }
            if (!Schema::hasColumn('assignments', 'id_slot')) {
                $table->unsignedBigInteger('id_slot')->nullable()->index();
            }
            if (!Schema::hasColumn('assignments', 'academic_year')) {
                $table->string('academic_year', 20)->nullable();
            }
            if (!Schema::hasColumn('assignments', 'semester')) {
                $table->string('semester', 15)->nullable();
            }
            if (!Schema::hasColumn('assignments', 'urutan_tp')) {
                $table->unsignedInteger('urutan_tp')->nullable();
            }
            if (!Schema::hasColumn('assignments', 'fungsi_asesmen')) {
                $table->string('fungsi_asesmen', 20)->default('SUMATIF');
            }
            if (!Schema::hasColumn('assignments', 'jenis_kegiatan')) {
                $table->string('jenis_kegiatan', 30)->default('TUGAS');
            }
            if (!Schema::hasColumn('assignments', 'bentuk_bukti')) {
                $table->string('bentuk_bukti', 30)->default('UPLOAD_FILE');
            }
            if (!Schema::hasColumn('assignments', 'wajib_urut')) {
                $table->boolean('wajib_urut')->default(true);
            }
            if (!Schema::hasColumn('assignments', 'has_deadline')) {
                $table->boolean('has_deadline')->default(true);
            }
            if (!Schema::hasColumn('assignments', 'id_live_exam')) {
                $table->unsignedBigInteger('id_live_exam')->nullable();
            }
            if (!Schema::hasColumn('assignments', 'is_cross_tp')) {
                $table->boolean('is_cross_tp')->default(false);
            }
        });

        // 7. Pemetaan Ulangan Harian / Penilaian Sumatif Lintas TP
        if (!Schema::hasTable('assignment_tp_mappings')) {
            Schema::create('assignment_tp_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_tugas')->constrained('assignments', 'id_tugas')->cascadeOnDelete();
                $table->foreignId('id_tp')->constrained('learning_objectives', 'id_tp')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['id_tugas', 'id_tp'], 'uq_assignment_tp_map');
            });
        }

        // 8. Perluasan additive pada assignment_submissions (first_submitted_at, teks/tautan, remedial)
        Schema::table('assignment_submissions', function (Blueprint $table) {
            if (!Schema::hasColumn('assignment_submissions', 'jawaban_teks')) {
                $table->text('jawaban_teks')->nullable();
            }
            if (!Schema::hasColumn('assignment_submissions', 'tautan_url')) {
                $table->string('tautan_url', 500)->nullable();
            }
            if (!Schema::hasColumn('assignment_submissions', 'first_submitted_at')) {
                $table->dateTime('first_submitted_at')->nullable();
            }
            if (!Schema::hasColumn('assignment_submissions', 'attempt_number')) {
                $table->unsignedSmallInteger('attempt_number')->default(1);
            }
            if (!Schema::hasColumn('assignment_submissions', 'is_late')) {
                $table->boolean('is_late')->default(false);
            }
            if (!Schema::hasColumn('assignment_submissions', 'is_remedial')) {
                $table->boolean('is_remedial')->default(false);
            }
            if (!Schema::hasColumn('assignment_submissions', 'nilai_awal')) {
                $table->unsignedTinyInteger('nilai_awal')->nullable();
            }
            if (!Schema::hasColumn('assignment_submissions', 'nilai_remedial')) {
                $table->unsignedTinyInteger('nilai_remedial')->nullable();
            }
            if (!Schema::hasColumn('assignment_submissions', 'catatan_remedial')) {
                $table->text('catatan_remedial')->nullable();
            }
        });

        // Backfill first_submitted_at untuk submission lama yang sudah ada
        DB::table('assignment_submissions')
            ->whereNull('first_submitted_at')
            ->update(['first_submitted_at' => DB::raw('submitted_at')]);

        // 9. Skor per TP untuk Ulangan Harian / Asesmen Lintas TP
        if (!Schema::hasTable('submission_tp_scores')) {
            Schema::create('submission_tp_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_pengumpulan')->constrained('assignment_submissions', 'id_pengumpulan')->cascadeOnDelete();
                $table->foreignId('id_tp')->constrained('learning_objectives', 'id_tp')->cascadeOnDelete();
                $table->decimal('nilai', 5, 2)->nullable();
                $table->string('catatan')->nullable();
                $table->timestamps();

                $table->unique(['id_pengumpulan', 'id_tp'], 'uq_sub_tp_score');
            });
        }

        // 10. Histori pengumpulan, revisi nilai, penolakan, dan remedial
        if (!Schema::hasTable('assignment_submission_histories')) {
            Schema::create('assignment_submission_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_pengumpulan')->nullable()->index();
                $table->foreignId('id_tugas')->constrained('assignments', 'id_tugas')->cascadeOnDelete();
                $table->foreignId('id_siswa')->constrained('students', 'id_siswa')->cascadeOnDelete();
                $table->string('event_type', 30); // SUBMIT | RESUBMIT | GRADE | REVISE_GRADE | REJECT | REMEDIAL_GRADE
                $table->unsignedTinyInteger('nilai_lama')->nullable();
                $table->unsignedTinyInteger('nilai_baru')->nullable();
                $table->string('status_lama', 30)->nullable();
                $table->string('status_baru', 30)->nullable();
                $table->text('catatan')->nullable();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('actor_role', 30)->nullable();
                $table->timestamps();
            });
        }

        // 11. Dispensasi pembukaan kunci urutan tugas oleh guru (dengan alasan & audit log)
        if (!Schema::hasTable('assignment_unlock_dispensations')) {
            Schema::create('assignment_unlock_dispensations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_tugas')->constrained('assignments', 'id_tugas')->cascadeOnDelete();
                $table->foreignId('id_siswa')->constrained('students', 'id_siswa')->cascadeOnDelete();
                $table->foreignId('granted_by')->constrained('teachers', 'id_guru')->cascadeOnDelete();
                $table->string('alasan');
                $table->timestamps();

                $table->unique(['id_tugas', 'id_siswa'], 'uq_dispensation_tugas_siswa');
            });
        }

        // 12. Tautan sesi KBM ke CP / Materi / TP / Tugas Perangkat Pembelajaran
        Schema::table('kbm_sessions', function (Blueprint $table) {
            if (!Schema::hasColumn('kbm_sessions', 'id_cp')) {
                $table->unsignedBigInteger('id_cp')->nullable();
            }
            if (!Schema::hasColumn('kbm_sessions', 'id_tp')) {
                $table->unsignedBigInteger('id_tp')->nullable();
            }
            if (!Schema::hasColumn('kbm_sessions', 'id_cp_material')) {
                $table->unsignedBigInteger('id_cp_material')->nullable();
            }
            if (!Schema::hasColumn('kbm_sessions', 'id_tugas_fokus')) {
                $table->unsignedBigInteger('id_tugas_fokus')->nullable();
            }
        });

        // 13. Kewenangan server-side Admin Kurikulum & cakupan kelas monitoring
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'can_monitor_curriculum')) {
                $table->boolean('can_monitor_curriculum')->default(false);
            }
            if (!Schema::hasColumn('users', 'monitoring_class_ids')) {
                $table->json('monitoring_class_ids')->nullable();
            }
        });

        DB::table('users')->where('role', 'ADMIN')->update(['can_monitor_curriculum' => true]);
        if (Schema::hasTable('app_settings')) {
            DB::table('app_settings')->where('default_sync_mode', 'MERGE_SAFE')->update(['default_sync_mode' => 'FULL_REPLACE']);
        }

        // 14. Opsi skema penilaian Kurikulum Merdeka (Murni Rata-rata TP vs Kombinasi TP + STS/SAS) & kebijakan remedial
        Schema::table('school_grading_configs', function (Blueprint $table) {
            if (!Schema::hasColumn('school_grading_configs', 'skema_penilaian')) {
                $table->string('skema_penilaian', 30)->default('MURNI_TP'); // MURNI_TP | KOMBINASI_TP_SAS | LEGACY_BOBOT
            }
            if (!Schema::hasColumn('school_grading_configs', 'bobot_sumatif_tp')) {
                $table->unsignedTinyInteger('bobot_sumatif_tp')->default(100);
            }
            if (!Schema::hasColumn('school_grading_configs', 'kebijakan_remedial')) {
                $table->string('kebijakan_remedial', 30)->default('BATAS_KKTP'); // BATAS_KKTP | NILAI_TERAKHIR | RATA_RATA
            }
            if (!Schema::hasColumn('school_grading_configs', 'policy_version')) {
                $table->string('policy_version', 30)->default('2026.1-KM');
            }
        });

        // 15. Alur pelaporan rapor profesional (draft -> ditinjau -> disahkan -> dikunci)
        Schema::table('report_cards', function (Blueprint $table) {
            if (!Schema::hasColumn('report_cards', 'academic_year')) {
                $table->string('academic_year', 20)->nullable();
            }
            if (!Schema::hasColumn('report_cards', 'semester')) {
                $table->string('semester', 15)->nullable();
            }
            if (!Schema::hasColumn('report_cards', 'nilai_rata_tp')) {
                $table->decimal('nilai_rata_tp', 5, 2)->nullable();
            }
            if (!Schema::hasColumn('report_cards', 'status_kelengkapan')) {
                $table->string('status_kelengkapan', 20)->default('SEMENTARA'); // SEMENTARA | LENGKAP
            }
            if (!Schema::hasColumn('report_cards', 'status_approval')) {
                $table->string('status_approval', 20)->default('DRAFT'); // DRAFT | DITINJAU | DISAHKAN | DIKUNCI
            }
            if (!Schema::hasColumn('report_cards', 'policy_version')) {
                $table->string('policy_version', 30)->nullable();
            }
            if (!Schema::hasColumn('report_cards', 'locked_at')) {
                $table->dateTime('locked_at')->nullable();
            }
            if (!Schema::hasColumn('report_cards', 'locked_by')) {
                $table->unsignedBigInteger('locked_by')->nullable();
            }
            if (!Schema::hasColumn('report_cards', 'unlock_reason')) {
                $table->string('unlock_reason')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_unlock_dispensations');
        Schema::dropIfExists('assignment_submission_histories');
        Schema::dropIfExists('submission_tp_scores');
        Schema::dropIfExists('assignment_tp_mappings');
        Schema::dropIfExists('tp_assessment_slots');
        Schema::dropIfExists('tp_materials');
        Schema::dropIfExists('cp_materials');
        Schema::dropIfExists('curriculum_cps');
    }
};
