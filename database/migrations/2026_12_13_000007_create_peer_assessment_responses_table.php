<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Perluas kolom tipe pada questionnaires agar mendukung REKAN_SEJAWAT di MySQL/MariaDB maupun SQLite
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE questionnaires MODIFY COLUMN tipe ENUM('GURU_MAPEL', 'WALI_KELAS', 'REKAN_SEJAWAT') NOT NULL");
        } else {
            Schema::table('questionnaires', function (Blueprint $table) {
                $table->string('tipe', 40)->change();
            });
        }

        if (!Schema::hasTable('peer_assessment_responses')) {
            Schema::create('peer_assessment_responses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_questionnaire');
                $table->unsignedBigInteger('id_guru_penilai');
                $table->unsignedBigInteger('id_guru_target');
                $table->unsignedBigInteger('id_q_question');
                $table->unsignedTinyInteger('rating_score')->default(0);
                $table->text('komentar')->nullable();
                $table->timestamps();

                $table->unique(
                    ['id_questionnaire', 'id_guru_penilai', 'id_guru_target', 'id_q_question'],
                    'unique_peer_assessment_resp'
                );
                $table->foreign('id_questionnaire')->references('id_questionnaire')->on('questionnaires')->onDelete('cascade');
                $table->foreign('id_guru_penilai')->references('id_guru')->on('teachers')->onDelete('cascade');
                $table->foreign('id_guru_target')->references('id_guru')->on('teachers')->onDelete('cascade');
                $table->foreign('id_q_question')->references('id_q_question')->on('questionnaire_questions')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('peer_assessment_responses');

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE questionnaires MODIFY COLUMN tipe ENUM('GURU_MAPEL', 'WALI_KELAS') NOT NULL");
        }
    }
};
