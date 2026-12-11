<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignment_submissions', function (Blueprint $table) {
            $table->id('id_pengumpulan');
            $table->foreignId('id_tugas')->constrained('assignments', 'id_tugas')->cascadeOnDelete();
            $table->foreignId('id_siswa')->constrained('students', 'id_siswa')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name');
            $table->string('file_type');
            $table->unsignedBigInteger('file_size');
            $table->text('catatan')->nullable();
            $table->dateTime('submitted_at')->useCurrent();
            $table->enum('status', ['TERKIRIM', 'DINILAI', 'DITOLAK'])->default('TERKIRIM');
            $table->unsignedTinyInteger('nilai')->nullable(); // 0-100
            $table->text('feedback')->nullable();
            $table->dateTime('graded_at')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('teachers', 'id_guru')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id_tugas', 'id_siswa']);
            $table->index(['id_tugas', 'status']);
            $table->index(['id_siswa', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_submissions');
    }
};