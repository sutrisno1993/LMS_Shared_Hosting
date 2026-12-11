<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\DataSyncLog;
use App\Services\SitabSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class TimetableSyncController extends Controller
{
    public function syncAll(Request $request, SitabSyncService $syncService)
    {
        // 1. Validasi Token Bearer (prioritas config/.env, fallback ke pengaturan UI app_settings)
        $token = $request->bearerToken();
        $expectedKey = config('services.sitab.key') ?: AppSetting::current()->sitab_api_key;

        if (empty($expectedKey)) {
            $this->writeLog('API', 'FULL_REPLACE', 'UNAUTHORIZED', [], $request->ip(), 'Percobaan sinkronisasi ditolak: Token API belum diatur di Pengaturan LMS.');
            return response()->json([
                'message' => 'Token API Sinkronisasi belum diatur di LMS. Silakan atur Token di menu Admin LMS -> Mode & Kurikulum -> Tab Sinkronisasi & Log Data.',
            ], 401);
        }

        if (!$token || !hash_equals((string) $expectedKey, (string) $token)) {
            $this->writeLog('API', 'FULL_REPLACE', 'UNAUTHORIZED', [], $request->ip(), 'Percobaan sinkronisasi ditolak: Token Bearer tidak cocok.');
            return response()->json([
                'message' => 'Unauthorized Access - Invalid Token (Token Bearer tidak cocok dengan Token API di LMS).',
            ], 401);
        }

        $data = $request->all();
        $syncMode = $request->input('sync_mode'); // Opsional: FULL_REPLACE | REPLACE_SITAB_ONLY | MERGE_SAFE

        try {
            $summary = $syncService->sync($data, $syncMode);
            $this->writeLog('API', $summary['mode'] ?? 'FULL_REPLACE', 'SUCCESS', $summary, $request->ip(), 'Sinkronisasi data master & jadwal melalui API berhasil diproses.');

            return response()->json([
                'status'  => 'SUCCESS',
                'message' => 'Sinkronisasi data master dan jadwal ke LMS berhasil diproses.',
                'summary' => $summary,
            ], 200);
        } catch (\Exception $e) {
            $this->writeLog('API', $syncMode ?: 'FULL_REPLACE', 'FAILED', [], $request->ip(), 'Gagal sinkronisasi: ' . $e->getMessage());
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Gagal melakukan sinkronisasi database LMS: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function writeLog(string $channel, string $mode, string $status, array $summary, ?string $ip, string $notes): void
    {
        try {
            if (Schema::hasTable('data_sync_logs')) {
                DataSyncLog::create([
                    'channel' => $channel,
                    'mode' => strtoupper($mode),
                    'status' => $status,
                    'teachers_count' => (int) ($summary['teachers_synced'] ?? 0),
                    'classes_count' => (int) ($summary['classes_synced'] ?? 0),
                    'subjects_count' => (int) ($summary['subjects_synced'] ?? 0),
                    'allocations_count' => (int) ($summary['class_subjects_synced'] ?? 0),
                    'timetables_count' => (int) ($summary['timetable_synced'] ?? 0),
                    'ip_address' => $ip,
                    'notes' => $notes,
                ]);
            }
        } catch (\Throwable $t) {
            // Jangan gagalkan respons utama jika pencatatan log terkendala
        }
    }
}
