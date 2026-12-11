<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (!Schema::hasColumn('students', 'status_siswa')) {
                $table->string('status_siswa', 30)->default('AKTIF')->after('id_kelas');
                $table->date('tanggal_masuk')->nullable()->after('status_siswa');
                $table->string('jenis_masuk', 30)->default('SISWA_BARU')->after('tanggal_masuk');
                $table->string('asal_sekolah')->nullable()->after('jenis_masuk');
                $table->date('tanggal_keluar')->nullable()->after('asal_sekolah');
                $table->text('alasan_keluar')->nullable()->after('tanggal_keluar');
                $table->string('sekolah_tujuan')->nullable()->after('alasan_keluar');
                $table->string('nomor_surat_keluar')->nullable()->after('sekolah_tujuan');
                $table->string('file_surat_keluar')->nullable()->after('nomor_surat_keluar');
                $table->string('kelas_terakhir')->nullable()->after('file_surat_keluar');
            }
        });

        if (!Schema::hasTable('student_mutations')) {
            Schema::create('student_mutations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_siswa');
                $table->enum('tipe', ['MASUK', 'KELUAR']);
                $table->string('kategori', 40); // SISWA_BARU, PINDAHAN_MASUK, MENGUNDURKAN_DIRI, PINDAH_SEKOLAH, DIKELUARKAN
                $table->date('tanggal_mutasi');
                $table->string('nama_kelas', 100)->nullable();
                $table->text('alasan')->nullable();
                $table->string('sekolah_asal_tujuan')->nullable();
                $table->string('nomor_surat', 150)->nullable();
                $table->string('file_surat')->nullable();
                $table->unsignedBigInteger('dicatat_oleh')->nullable();
                $table->timestamps();

                $table->foreign('id_siswa')->references('id_siswa')->on('students')->onDelete('cascade');
                $table->index(['tanggal_mutasi', 'tipe']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_mutations');

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn([
                'status_siswa',
                'tanggal_masuk',
                'jenis_masuk',
                'asal_sekolah',
                'tanggal_keluar',
                'alasan_keluar',
                'sekolah_tujuan',
                'nomor_surat_keluar',
                'file_surat_keluar',
                'kelas_terakhir',
            ]);
        });
    }
};
