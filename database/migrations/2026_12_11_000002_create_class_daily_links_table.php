<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('class_daily_links')) {
            Schema::create('class_daily_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_kelas');
                $table->date('tanggal')->index();
                $table->string('share_token', 64)->unique();
                $table->json('foto_kegiatan_pagi')->nullable();
                $table->string('catatan_pagi', 255)->nullable();
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('show_ranking')->default(true);
                $table->timestamps();

                $table->unique(['id_kelas', 'tanggal'], 'uniq_class_daily_link');
                $table->foreign('id_kelas')->references('id_kelas')->on('classes')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_daily_links');
    }
};
