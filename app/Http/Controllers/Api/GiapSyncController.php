<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Student;
use App\Models\StudentPracticeProgress;
use App\Models\StudentPracticeSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GiapSyncController extends Controller
{
    public function syncLatihan(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeRequest($request)) {
            return $authError;
        }

        $validated = $request->validate([
            'tipe'    => ['nullable', 'string', 'max:40'],
            'nis'     => ['required', 'string', 'max:30'],
            'sesi_id' => ['required', 'integer'],
            'payload' => ['required', 'array'],
        ]);

        $nis = trim($validated['nis']);
        $student = Student::withoutGlobalScope('active')->where('nis', $nis)->first();

        if (! $student) {
            return response()->json([
                'status'  => 'NOT_FOUND',
                'message' => "Siswa dengan NIS {$nis} tidak ditemukan di LMS.",
            ], 404);
        }

        $payload = $validated['payload'];
        $kategoriId = (int) ($payload['kategori_id'] ?? 1);
        $fallbackCats = [
            1 => ['slug' => 'literasi', 'nama' => 'Literasi'],
            2 => ['slug' => 'numerasi', 'nama' => 'Numerasi'],
            3 => ['slug' => 'literasi-digital', 'nama' => 'Literasi Digital'],
            4 => ['slug' => 'pemecahan-masalah', 'nama' => 'Pemecahan Masalah'],
            5 => ['slug' => 'logika-penalaran', 'nama' => 'Logika & Penalaran'],
        ];
        $kategoriSlug = (string) ($payload['kategori_slug'] ?? ($fallbackCats[$kategoriId]['slug'] ?? 'umum'));
        $kategoriNama = (string) ($payload['kategori_nama'] ?? ($fallbackCats[$kategoriId]['nama'] ?? ucfirst(str_replace('-', ' ', $kategoriSlug))));
        $levelAngka = (int) ($payload['level_angka'] ?? 1);
        $nextLevel = (int) ($payload['next_level'] ?? $levelAngka);
        $highestPassed = (int) ($payload['highest_passed_level'] ?? (($payload['status'] ?? '') === 'LULUS' ? $levelAngka : 0));
        $status = strtoupper((string) ($payload['status'] ?? 'MENGULANG'));
        $tanggal = substr((string) ($payload['tanggal'] ?? now()->toDateString()), 0, 10);
        $finishedAt = ! empty($payload['finished_at'])
            ? date('Y-m-d H:i:s', strtotime((string) $payload['finished_at']))
            : now()->toDateTimeString();

        DB::transaction(function () use (
            $validated,
            $student,
            $nis,
            $payload,
            $kategoriId,
            $kategoriSlug,
            $kategoriNama,
            $levelAngka,
            $nextLevel,
            $highestPassed,
            $status,
            $tanggal,
            $finishedAt
        ) {
            StudentPracticeSession::updateOrCreate(
                ['external_sesi_id' => (int) $validated['sesi_id']],
                [
                    'id_siswa'            => $student->id_siswa,
                    'nis'                 => $nis,
                    'id_kelas'            => $student->id_kelas,
                    'shift'               => $payload['shift'] ?? null,
                    'tanggal'             => $tanggal,
                    'kategori_slug'       => $kategoriSlug,
                    'kategori_nama'       => $kategoriNama,
                    'level_angka'         => $levelAngka,
                    'status'              => $status,
                    'jumlah_soal'         => (int) ($payload['jumlah_soal'] ?? 0),
                    'jumlah_benar'        => (int) ($payload['jumlah_benar'] ?? 0),
                    'skor'                => (float) ($payload['skor'] ?? 0),
                    'durasi_detik'        => (int) ($payload['durasi_detik'] ?? 0),
                    'pelanggaran_count'   => (int) ($payload['pelanggaran_count'] ?? 0),
                    'sprint_summary_json' => $payload['sprint_summary'] ?? null,
                    'finished_at'         => $finishedAt,
                ]
            );

            $agg = StudentPracticeSession::query()
                ->where('id_siswa', $student->id_siswa)
                ->where('kategori_slug', $kategoriSlug)
                ->selectRaw('COUNT(*) as total_sesi, SUM(CASE WHEN status = "LULUS" THEN 1 ELSE 0 END) as total_lulus, MAX(CASE WHEN status = "LULUS" THEN level_angka ELSE 0 END) as max_passed')
                ->first();

            $existingProg = StudentPracticeProgress::query()
                ->where('id_siswa', $student->id_siswa)
                ->where('kategori_slug', $kategoriSlug)
                ->first();

            $calcHighest = max((int) ($agg->max_passed ?? 0), $highestPassed, (int) ($existingProg->highest_passed_level ?? 0));
            $calcCurrent = max($nextLevel, $calcHighest + 1, (int) ($existingProg->current_level ?? 1));

            StudentPracticeProgress::updateOrCreate(
                [
                    'id_siswa'      => $student->id_siswa,
                    'kategori_slug' => $kategoriSlug,
                ],
                [
                    'nis'                  => $nis,
                    'kategori_id'          => $kategoriId,
                    'kategori_nama'        => $kategoriNama,
                    'current_level'        => $calcCurrent,
                    'highest_passed_level' => $calcHighest,
                    'total_sesi'           => (int) ($agg->total_sesi ?? 1),
                    'total_lulus'          => (int) ($agg->total_lulus ?? 0),
                    'last_skor'            => (float) ($payload['skor'] ?? 0),
                    'last_practiced_at'    => $finishedAt,
                ]
            );
        });

        return response()->json([
            'status'  => 'SUCCESS',
            'message' => "Progres latihan siswa {$nis} ({$kategoriNama}) tersimpan.",
        ], 200);
    }

    private function authorizeRequest(Request $request): ?JsonResponse
    {
        $token = $request->bearerToken();
        $expectedKey = config('services.sitab.key') ?: AppSetting::current()->sitab_api_key;

        if (empty($expectedKey)) {
            return response()->json([
                'message' => 'Token API Sinkronisasi belum diatur di LMS (SITAB_API_KEY / app_settings).',
            ], 500);
        }

        if (! $token || ! hash_equals((string) $expectedKey, (string) $token)) {
            return response()->json([
                'message' => 'Unauthorized Access - Invalid Bearer Token.',
            ], 401);
        }

        return null;
    }
}
