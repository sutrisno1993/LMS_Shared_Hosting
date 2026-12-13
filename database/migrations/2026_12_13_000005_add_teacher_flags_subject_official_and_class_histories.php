<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            if (!Schema::hasColumn('teachers', 'is_honorer')) {
                $table->boolean('is_honorer')->default(false)->after('is_active');
            }
            if (!Schema::hasColumn('teachers', 'is_struktural')) {
                $table->boolean('is_struktural')->default(false)->after('is_honorer');
            }
            if (!Schema::hasColumn('teachers', 'jabatan_struktural')) {
                $table->string('jabatan_struktural', 120)->nullable()->after('is_struktural');
            }
        });

        Schema::table('subjects', function (Blueprint $table) {
            if (!Schema::hasColumn('subjects', 'nama_resmi_rapor')) {
                $table->string('nama_resmi_rapor', 255)->nullable()->after('nama_mapel');
            }
        });

        if (!Schema::hasTable('student_class_histories')) {
            Schema::create('student_class_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_siswa');
                $table->unsignedBigInteger('id_kelas')->nullable();
                $table->string('nama_kelas_snapshot', 100)->nullable();
                $table->string('academic_year', 20);
                $table->enum('status', ['AKTIF', 'NAIK_KELAS', 'TINGGAL_KELAS', 'LULUS'])->default('AKTIF');
                $table->string('catatan', 255)->nullable();
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->timestamps();

                $table->index(['id_siswa', 'academic_year']);
                $table->foreign('id_siswa')->references('id_siswa')->on('students')->onDelete('cascade');
                $table->foreign('id_kelas')->references('id_kelas')->on('classes')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_class_histories');

        Schema::table('subjects', function (Blueprint $table) {
            if (Schema::hasColumn('subjects', 'nama_resmi_rapor')) {
                $table->dropColumn('nama_resmi_rapor');
            }
        });

        Schema::table('teachers', function (Blueprint $table) {
            foreach (['jabatan_struktural', 'is_struktural', 'is_honorer'] as $col) {
                if (Schema::hasColumn('teachers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
