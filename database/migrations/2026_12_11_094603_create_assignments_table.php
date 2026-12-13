<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id('id_tugas');
            $table->foreignId('id_kbm_session')->nullable()->constrained('kbm_sessions', 'id')->nullOnDelete();
            $table->foreignId('id_mapel')->constrained('subjects', 'id_mapel')->cascadeOnDelete();
            $table->foreignId('id_kelas')->constrained('classes', 'id_kelas')->cascadeOnDelete();
            $table->foreignId('id_guru')->constrained('teachers', 'id_guru')->cascadeOnDelete();
            $table->string('judul');
            $table->text('deskripsi')->nullable();
            $table->enum('tipe', ['HARIAN', 'PROJECT'])->default('HARIAN');
            $table->dateTime('deadline');
            $table->unsignedInteger('max_file_mb')->default(20);
            $table->json('allowed_ext')->default(json_encode(['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'xlsx', 'zip']));
            $table->enum('status', ['DRAFT', 'AKTIF', 'SELESAI', 'DITUTUP'])->default('DRAFT');
            $table->timestamps();

            $table->index(['id_kbm_session', 'status']);
            $table->index(['id_kelas', 'id_mapel', 'status']);
            $table->index(['id_guru', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignments');
    }
};