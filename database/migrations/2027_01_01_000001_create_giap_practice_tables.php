<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_practice_progress')) {
            Schema::create('student_practice_progress', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_siswa')->index();
                $table->string('nis', 30)->index();
                $table->unsignedTinyInteger('kategori_id')->default(1);
                $table->string('kategori_slug', 60);
                $table->string('kategori_nama', 100);
                $table->unsignedInteger('current_level')->default(1);
                $table->unsignedInteger('highest_passed_level')->default(0);
                $table->unsignedInteger('total_sesi')->default(0);
                $table->unsignedInteger('total_lulus')->default(0);
                $table->decimal('last_skor', 5, 2)->nullable();
                $table->dateTime('last_practiced_at')->nullable();
                $table->timestamps();

                $table->unique(['id_siswa', 'kategori_slug'], 'uq_practice_siswa_kat');
            });
        }

        if (! Schema::hasTable('student_practice_sessions')) {
            Schema::create('student_practice_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('external_sesi_id')->unique();
                $table->unsignedBigInteger('id_siswa')->index();
                $table->string('nis', 30)->index();
                $table->unsignedBigInteger('id_kelas')->nullable()->index();
                $table->string('shift', 20)->nullable();
                $table->date('tanggal')->index();
                $table->string('kategori_slug', 60);
                $table->string('kategori_nama', 100);
                $table->unsignedInteger('level_angka')->default(1);
                $table->string('status', 25)->default('MENGULANG');
                $table->unsignedInteger('jumlah_soal')->default(0);
                $table->unsignedInteger('jumlah_benar')->default(0);
                $table->decimal('skor', 5, 2)->default(0);
                $table->unsignedInteger('durasi_detik')->default(0);
                $table->unsignedInteger('pelanggaran_count')->default(0);
                $table->json('sprint_summary_json')->nullable();
                $table->dateTime('finished_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_practice_sessions');
        Schema::dropIfExists('student_practice_progress');
    }
};
