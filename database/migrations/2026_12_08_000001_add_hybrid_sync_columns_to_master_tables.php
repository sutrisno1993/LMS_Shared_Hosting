<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Longgarkan kolom teachers agar bisa input manual dari UI tanpa bergantung payload SITAB
        Schema::table('teachers', function (Blueprint $table) {
            $table->integer('kode_guru')->nullable()->change();
            $table->json('hari_tersedia')->nullable()->change();
            $table->string('source', 20)->default('MANUAL')->after('no_wa');
            $table->string('external_ref')->nullable()->after('source');
            $table->boolean('is_active')->default(true)->after('external_ref');
        });

        // 2. Classes
        Schema::table('classes', function (Blueprint $table) {
            $table->string('source', 20)->default('MANUAL')->after('jurusan');
            $table->string('external_ref')->nullable()->after('source');
            $table->boolean('is_active')->default(true)->after('external_ref');
        });

        // 3. Subjects
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('kategori_mapel')->default('Umum')->change();
            $table->string('source', 20)->default('MANUAL')->after('kkm');
            $table->string('external_ref')->nullable()->after('source');
            $table->boolean('is_active')->default(true)->after('external_ref');
        });

        // 4. Teacher Subjects (Many-to-Many Guru <-> Mapel)
        Schema::table('teacher_subjects', function (Blueprint $table) {
            $table->string('source', 20)->default('MANUAL')->after('id_mapel');
        });

        // 5. Class Subjects (Alokasi Mapel per Kelas)
        Schema::table('class_subjects', function (Blueprint $table) {
            $table->integer('durasi_jp')->default(2)->change();
            $table->string('source', 20)->default('MANUAL')->after('id_guru_mutlak');
        });

        // 6. Timetable (Jadwal Pelajaran Mingguan)
        Schema::table('timetable', function (Blueprint $table) {
            $table->string('source', 20)->default('MANUAL')->after('original_guru_id');
        });
    }

    public function down(): void
    {
        Schema::table('timetable', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::table('class_subjects', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::table('teacher_subjects', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn(['source', 'external_ref', 'is_active']);
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn(['source', 'external_ref', 'is_active']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['source', 'external_ref', 'is_active']);
        });
    }
};
