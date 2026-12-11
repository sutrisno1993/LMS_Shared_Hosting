<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('students') && !Schema::hasColumn('students', 'is_petugas_absen')) {
            Schema::table('students', function (Blueprint $table) {
                $table->boolean('is_petugas_absen')->default(false)->after('status_siswa')->index();
            });
        }

        if (!Schema::hasTable('student_daily_attendances')) {
            Schema::create('student_daily_attendances', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_siswa');
                $table->unsignedBigInteger('id_kelas');
                $table->date('tanggal')->index();
                $table->string('status', 20)->default('HADIR'); // HADIR | SAKIT | IZIN | ALPA
                $table->boolean('is_terlambat')->default(false);
                $table->time('waktu_datang')->nullable();
                $table->string('keterangan', 255)->nullable();
                $table->string('recorded_by_role', 30)->default('PETUGAS_SISWA'); // PETUGAS_SISWA | WALI_KELAS | PIKET | ADMIN
                $table->unsignedBigInteger('recorded_by_user_id')->nullable();
                $table->boolean('is_locked_walas')->default(false);
                $table->timestamps();

                $table->unique(['id_siswa', 'tanggal'], 'uniq_student_daily_att');
                $table->index(['id_kelas', 'tanggal'], 'idx_class_daily_att');
                $table->foreign('id_siswa')->references('id_siswa')->on('students')->cascadeOnDelete();
                $table->foreign('id_kelas')->references('id_kelas')->on('classes')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('attendance_anomalies')) {
            Schema::create('attendance_anomalies', function (Blueprint $table) {
                $table->id();
                $table->date('tanggal')->index();
                $table->unsignedBigInteger('id_siswa');
                $table->unsignedBigInteger('id_kelas')->index();
                $table->unsignedBigInteger('id_kbm_session');
                $table->unsignedBigInteger('id_mapel')->nullable();
                $table->unsignedBigInteger('id_guru')->nullable();
                $table->string('jenis_anomali', 40)->default('BOLOS_SESI');
                $table->string('status_sebelumnya', 190)->nullable();
                $table->text('deskripsi')->nullable();
                $table->boolean('is_resolved')->default(false)->index();
                $table->string('resolved_note', 255)->nullable();
                $table->timestamps();

                $table->unique(['id_kbm_session', 'id_siswa'], 'uniq_session_student_anomaly');
                $table->foreign('id_siswa')->references('id_siswa')->on('students')->cascadeOnDelete();
                $table->foreign('id_kelas')->references('id_kelas')->on('classes')->cascadeOnDelete();
                $table->foreign('id_kbm_session')->references('id')->on('kbm_sessions')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_anomalies');
        Schema::dropIfExists('student_daily_attendances');

        if (Schema::hasTable('students') && Schema::hasColumn('students', 'is_petugas_absen')) {
            Schema::table('students', function (Blueprint $table) {
                $table->dropColumn('is_petugas_absen');
            });
        }
    }
};
