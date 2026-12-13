<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questionnaires', function (Blueprint $table) {
            if (!Schema::hasColumn('questionnaires', 'public_token')) {
                $table->string('public_token', 64)->nullable()->unique()->after('is_active');
            }
        });

        // Isi public_token untuk kuesioner yang sudah ada
        $existing = DB::table('questionnaires')->whereNull('public_token')->pluck('id_questionnaire');
        foreach ($existing as $id) {
            DB::table('questionnaires')->where('id_questionnaire', $id)->update([
                'public_token' => Str::random(32),
            ]);
        }

        Schema::table('questionnaire_responses', function (Blueprint $table) {
            if (!Schema::hasColumn('questionnaire_responses', 'respondent_type')) {
                $table->enum('respondent_type', ['SISWA', 'ORANG_TUA'])->default('SISWA')->after('id_siswa');
            }
            if (!Schema::hasColumn('questionnaire_responses', 'parent_name')) {
                $table->string('parent_name', 120)->nullable()->after('respondent_type');
            }
        });

        // Perbarui unique constraint agar SISWA & ORANG_TUA dapat mengisi untuk id_siswa yang sama
        try {
            Schema::table('questionnaire_responses', function (Blueprint $table) {
                $table->dropUnique('unique_response');
            });
        } catch (\Throwable $e) {
            // Abaikan jika index belum/tidak ada
        }

        try {
            Schema::table('questionnaire_responses', function (Blueprint $table) {
                $table->unique(
                    ['id_questionnaire', 'id_siswa', 'id_guru_target', 'id_q_question', 'respondent_type'],
                    'unique_response_by_type'
                );
            });
        } catch (\Throwable $e) {
            // Abaikan jika sudah ada
        }
    }

    public function down(): void
    {
        try {
            Schema::table('questionnaire_responses', function (Blueprint $table) {
                $table->dropUnique('unique_response_by_type');
            });
        } catch (\Throwable $e) {
        }

        Schema::table('questionnaire_responses', function (Blueprint $table) {
            if (Schema::hasColumn('questionnaire_responses', 'parent_name')) {
                $table->dropColumn('parent_name');
            }
            if (Schema::hasColumn('questionnaire_responses', 'respondent_type')) {
                $table->dropColumn('respondent_type');
            }
        });

        Schema::table('questionnaires', function (Blueprint $table) {
            if (Schema::hasColumn('questionnaires', 'public_token')) {
                $table->dropColumn('public_token');
            }
        });
    }
};
