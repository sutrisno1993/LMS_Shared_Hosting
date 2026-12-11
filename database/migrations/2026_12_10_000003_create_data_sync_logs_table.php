<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('data_sync_logs')) {
            Schema::create('data_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->string('channel', 30)->default('API'); // API | JSON_MANUAL
                $table->string('mode', 30)->default('FULL_REPLACE');
                $table->string('status', 20)->default('SUCCESS'); // SUCCESS | FAILED | UNAUTHORIZED
                $table->unsignedInteger('teachers_count')->default(0);
                $table->unsignedInteger('classes_count')->default(0);
                $table->unsignedInteger('subjects_count')->default(0);
                $table->unsignedInteger('allocations_count')->default(0);
                $table->unsignedInteger('timetables_count')->default(0);
                $table->string('ip_address', 64)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });

            // Salin riwayat sinkronisasi terakhir dari app_settings jika sudah pernah ada
            if (Schema::hasTable('app_settings')) {
                $setting = DB::table('app_settings')->first();
                if ($setting && !empty($setting->last_sitab_sync_at)) {
                    $sum = json_decode($setting->last_sitab_sync_summary ?? '{}', true) ?: [];
                    DB::table('data_sync_logs')->insert([
                        'channel' => 'API',
                        'mode' => $sum['mode'] ?? 'FULL_REPLACE',
                        'status' => 'SUCCESS',
                        'teachers_count' => (int) ($sum['teachers_synced'] ?? 0),
                        'classes_count' => (int) ($sum['classes_synced'] ?? 0),
                        'subjects_count' => (int) ($sum['subjects_synced'] ?? 0),
                        'allocations_count' => (int) ($sum['class_subjects_synced'] ?? 0),
                        'timetables_count' => (int) ($sum['timetable_synced'] ?? 0),
                        'ip_address' => '127.0.0.1',
                        'notes' => 'Sinkronisasi penuh data master & jadwal pelajaran berhasil diproses.',
                        'created_at' => $setting->last_sitab_sync_at,
                        'updated_at' => $setting->last_sitab_sync_at,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('data_sync_logs');
    }
};
