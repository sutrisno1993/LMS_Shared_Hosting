<?php

namespace App\Http\Middleware;

use App\Models\AppSetting;
use App\Models\KbmSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Artisan;
use Carbon\Carbon;

class EnsureDailyKbmGenerated
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin/*') || $request->is('guru/*') || $request->is('walikelas/*') || $request->is('siswa/*')) {
            $today = Carbon::today()->toDateString();

            $operationMode = 'PRO';
            try {
                $operationMode = AppSetting::current()->operation_mode ?? 'PRO';
            } catch (\Exception $e) {
                $operationMode = 'PRO';
            }

            if ($operationMode === 'SIMPLE') {
                // Mode Sederhana: TIDAK auto-generate jadwal & TIDAK ada auto-ALPA.
                // Hanya tutup otomatis sesi AKTIF dari hari-hari sebelumnya (pergantian hari).
                $this->closeYesterdaySimpleSessions($today);
                return $next($request);
            }

            // Mode Pro / Expert: Auto-generate dari timetable + cek ALPA real-time
            $cacheKey = 'kbm_generated_' . $today;

            if (!Cache::has($cacheKey)) {
                Artisan::call('kbm:generate-today', [
                    '--date' => $today
                ]);

                $endOfDay = Carbon::today()->endOfDay();
                Cache::put($cacheKey, true, $endOfDay);
            }

            $this->checkTeacherAlpa($today);
        }

        return $next($request);
    }

    /**
     * Mode Sederhana: Pada pergantian hari, sesi yang lupa diklik 'Selesai' otomatis ditutup.
     * Tetap dihitung sebagai mengajar (SELESAI + HADIR) jika absensi siswa sudah disimpan.
     */
    private function closeYesterdaySimpleSessions(string $today): void
    {
        $staleSessions = KbmSession::where('tanggal', '<', $today)
            ->whereIn('status_sesi', ['AKTIF', 'SCANNING'])
            ->get();

        foreach ($staleSessions as $session) {
            $attendanceSaved = $session->attendances()
                ->where('metode', 'MANUAL_GURU')
                ->exists();

            if ($attendanceSaved) {
                $session->update([
                    'status_sesi' => 'SELESAI',
                    'status_guru' => 'HADIR',
                    'waktu_scan_keluar' => Carbon::parse($session->tanggal)->endOfDay(),
                ]);
            } else {
                // Ditutup namun tidak dihitung jam mengajar karena absensi belum pernah disimpan
                $session->update([
                    'status_sesi' => 'KOSONG',
                    'status_guru' => 'PENDING',
                    'waktu_scan_keluar' => Carbon::parse($session->tanggal)->endOfDay(),
                ]);
            }
        }
    }

    /**
     * Mode Pro: Periksa sesi KBM PENDING yang sudah lewat waktu selesainya, lalu tandai Guru sebagai ALPA
     */
    private function checkTeacherAlpa($today)
    {
        $now = Carbon::now();
        $nowTime = $now->toTimeString();
        $dayIndex = $now->dayOfWeek;
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $hariEnum = strtoupper($days[$dayIndex]);

        KbmSession::where('tanggal', '<', $today)
            ->where('status_sesi', 'PENDING')
            ->update([
                'status_sesi' => 'KOSONG',
                'status_guru' => 'ALPA'
            ]);

        if ($hariEnum !== 'MINGGU') {
            $sessionsToday = KbmSession::with(['clas'])
                ->where('tanggal', $today)
                ->whereIn('status_sesi', ['PENDING', 'SCANNING', 'AKTIF'])
                ->get();

            foreach ($sessionsToday as $session) {
                if ($session->clas) {
                    $shift = $session->clas->shift_operasional;
                    $jp = \App\Models\JpSchedule::where('hari', $hariEnum)
                        ->where('shift', $shift)
                        ->where('jam_ke', $session->jam_ke)
                        ->first();

                    if ($jp && $jp->waktu_selesai) {
                        if ($nowTime > $jp->waktu_selesai) {
                            if ($session->status_sesi === 'PENDING') {
                                $session->status_sesi = 'KOSONG';
                                $session->status_guru = 'ALPA';
                            } else {
                                $session->status_sesi = 'SELESAI';
                            }
                            $session->save();
                        }
                    }
                }
            }
        }
    }
}
