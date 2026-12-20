<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cp_class_teachers')) {
            return;
        }

        Schema::create('cp_class_teachers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_cp');
            $table->unsignedBigInteger('id_kelas');
            $table->unsignedBigInteger('id_guru');
            $table->boolean('assigned_by_admin')->default(false);
            $table->timestamps();

            $table->unique(['id_cp', 'id_kelas'], 'cp_class_teachers_cp_kelas_unique');
            $table->index(['id_kelas', 'id_guru'], 'cp_class_teachers_kelas_guru_index');

            $table->foreign('id_cp')->references('id_cp')->on('curriculum_cps')->cascadeOnDelete();
            $table->foreign('id_kelas')->references('id_kelas')->on('classes')->cascadeOnDelete();
            $table->foreign('id_guru')->references('id_guru')->on('teachers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cp_class_teachers');
    }
};
