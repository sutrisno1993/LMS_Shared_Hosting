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
                if (!Schema::hasColumn('app_settings', 'school_official_name')) {
                    $table->string('school_official_name', 200)->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'school_sub_name')) {
                    $table->string('school_sub_name', 120)->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'school_address')) {
                    $table->text('school_address')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'school_phone')) {
                    $table->string('school_phone', 50)->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'report_city')) {
                    $table->string('report_city', 80)->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'principal_name')) {
                    $table->string('principal_name', 150)->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'principal_nip')) {
                    $table->string('principal_nip', 60)->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'left_logo_path')) {
                    $table->string('left_logo_path', 255)->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'sts_issue_date')) {
                    $table->date('sts_issue_date')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'sts_attendance_cutoff_date')) {
                    $table->date('sts_attendance_cutoff_date')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'sas_issue_date')) {
                    $table->date('sas_issue_date')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'sas_attendance_cutoff_date')) {
                    $table->date('sas_attendance_cutoff_date')->nullable();
                }
                if (!Schema::hasColumn('app_settings', 'khs_score_source')) {
                    $table->string('khs_score_source', 30)->default('SKEMA_AKTIF');
                }
                if (!Schema::hasColumn('app_settings', 'rapor_cp_mode')) {
                    $table->string('rapor_cp_mode', 30)->default('CP_SEMESTER');
                }
            });
        }

        if (Schema::hasTable('classes')) {
            Schema::table('classes', function (Blueprint $table) {
                if (!Schema::hasColumn('classes', 'nama_resmi_rapor')) {
                    $table->string('nama_resmi_rapor', 150)->nullable()->after('nama_kelas');
                }
            });
        }

        if (Schema::hasTable('subjects')) {
            Schema::table('subjects', function (Blueprint $table) {
                if (!Schema::hasColumn('subjects', 'kelompok_rapor')) {
                    $table->string('kelompok_rapor', 30)->nullable()->after('kategori_mapel');
                }
                if (!Schema::hasColumn('subjects', 'urutan_rapor')) {
                    $table->integer('urutan_rapor')->default(99)->after('kelompok_rapor');
                }
            });
        }

        if (!Schema::hasTable('vocational_programs')) {
            Schema::create('vocational_programs', function (Blueprint $table) {
                $table->id();
                $table->string('kode_jurusan', 50)->unique();
                $table->string('bidang_keahlian', 150);
                $table->string('program_keahlian', 150);
                $table->string('konsentrasi_keahlian', 150);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('student_report_walas_notes')) {
            Schema::create('student_report_walas_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_siswa');
                $table->string('academic_year', 20);
                $table->string('semester', 15);
                $table->string('periode', 10)->default('STS'); // STS | SAS
                $table->string('kelakuan', 10)->nullable();
                $table->string('kerajinan', 10)->nullable();
                $table->string('kerapihan', 10)->nullable();
                $table->text('catatan_walas')->nullable();
                $table->text('prestasi_catatan')->nullable();
                $table->json('ekstrakurikuler')->nullable();
                $table->integer('sakit_override')->nullable();
                $table->integer('izin_override')->nullable();
                $table->integer('alpa_override')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('id_siswa')->references('id_siswa')->on('students')->onDelete('cascade');
                $table->unique(['id_siswa', 'academic_year', 'semester', 'periode'], 'srwn_student_period_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_report_walas_notes');
        Schema::dropIfExists('vocational_programs');
    }
};
