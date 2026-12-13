<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite doesn't support MODIFY COLUMN or ENUM
        // This migration is for MySQL only - skip for SQLite
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement("ALTER TABLE kbm_sessions MODIFY COLUMN status_sesi ENUM('PENDING', 'SCANNING', 'AKTIF', 'SELESAI', 'KOSONG', 'EVENT') DEFAULT 'PENDING'");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement("ALTER TABLE kbm_sessions MODIFY COLUMN status_sesi ENUM('PENDING', 'AKTIF', 'SELESAI', 'KOSONG', 'EVENT') DEFAULT 'PENDING'");
    }
};