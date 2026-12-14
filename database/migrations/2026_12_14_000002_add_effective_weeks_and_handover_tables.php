<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('app_settings', 'kelas_xii_end_date')) {
                $table->date('kelas_xii_end_date')->nullable()->after('require_student_qr_validation');
            }
        });

        if (!Schema::hasTable('class_subject_teacher_histories')) {
            Schema::create('class_subject_teacher_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_class_subject');
                $table->unsignedBigInteger('id_guru_lama')->nullable();
                $table->unsignedBigInteger('id_guru_baru');
                $table->date('tanggal_efektif');
                $table->string('alasan', 255)->nullable();
                $table->boolean('handover_cp_tp')->default(true);
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->timestamps();

                $table->foreign('id_class_subject')->references('id_class_subject')->on('class_subjects')->onDelete('cascade');
                $table->foreign('id_guru_lama')->references('id_guru')->on('teachers')->nullOnDelete();
                $table->foreign('id_guru_baru')->references('id_guru')->on('teachers')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subject_teacher_histories');

        Schema::table('app_settings', function (Blueprint $table) {
            if (Schema::hasColumn('app_settings', 'kelas_xii_end_date')) {
                $table->dropColumn('kelas_xii_end_date');
            }
        });
    }
};
