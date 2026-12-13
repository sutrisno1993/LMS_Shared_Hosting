<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('teacher_leave_requests')) {
            Schema::create('teacher_leave_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_guru');
                $table->enum('jenis', ['SAKIT', 'IZIN']);
                $table->date('tanggal_mulai');
                $table->date('tanggal_selesai');
                $table->text('alasan');
                $table->string('foto_bukti', 255);
                $table->enum('status', ['PENDING', 'APPROVED', 'REJECTED'])->default('PENDING');
                $table->string('catatan_kurikulum', 255)->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->index(['id_guru', 'status']);
                $table->foreign('id_guru')->references('id_guru')->on('teachers')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_leave_requests');
    }
};
