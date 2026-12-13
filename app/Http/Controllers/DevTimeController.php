<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class DevTimeController extends Controller
{
    public function update(Request $request)
    {
        if (!app()->environment(['local', 'development'])) {
            abort(403, 'Unauthorized action in production.');
        }

        $target = Carbon::parse($request->target_time);
        $realTime = time();
        
        // Calculate offset in seconds (target_time - real_time)
        $offset = $target->timestamp - $realTime;

        if ($offset < 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'target_time' => 'Waktu simulasi hanya boleh diatur ke masa depan (ke depan).',
            ]);
        }

        Cache::forever('time_offset', $offset);
        
        // Clear schedules cache so it regenerates for the new simulated day
        for ($i = 0; $i < 7; $i++) {
            Cache::forget('jp_schedules_today_' . $i);
        }

        // Reset KBM sessions on the target simulated date back to PENDING
        // and delete related student attendances to allow clean KBM simulation testing
        $targetDate = $target->toDateString();
        Cache::forget('kbm_generated_' . $targetDate);
        
        $sessions = \App\Models\KbmSession::where('tanggal', $targetDate)->get();
        foreach ($sessions as $session) {
            $session->status_sesi = 'PENDING';
            $session->status_guru = 'PENDING';
            $session->waktu_scan_masuk = null;
            $session->waktu_scan_keluar = null;
            $session->materi_log = null;
            $session->save();

            \App\Models\StudentAttendance::where('id_kbm_session', $session->id)->delete();
        }

        return back()->with('success', 'Waktu simulasi berhasil diatur ke ' . $request->target_time);
    }

    public function reset()
    {
        if (!app()->environment(['local', 'development'])) {
            abort(403, 'Unauthorized action in production.');
        }

        Cache::forget('time_offset');
        
        // Clear schedules cache
        for ($i = 0; $i < 7; $i++) {
            Cache::forget('jp_schedules_today_' . $i);
        }

        return back()->with('success', 'Simulasi waktu direset ke waktu sistem riil.');
    }

    /**
     * Grup data "berjalan" (transaksional) yang boleh dibersihkan di mode development.
     * Data master (guru, kelas, mapel, siswa, user, CP-TP, definisi tugas, jadwal, event, pengaturan) TIDAK pernah disentuh.
     */
    public const RUNNING_DATA_GROUPS = [
        'ABSENSI_KBM' => [
            'label' => 'Absensi & Sesi KBM (sesi, absen sesi, absen harian siswa, link pantau, absen guru, anomali bolos, pembinaan)',
            'tables' => [
                'attendance_anomalies', 'student_attendances', 'kbm_sessions',
                'student_daily_attendances', 'class_daily_links',
                'teacher_attendances', 'student_disciplines',
            ],
        ],
        'TUGAS_NILAI' => [
            'label' => 'Pengumpulan Tugas & Nilai (submission, dispensasi, skor TP, nilai, rapor)',
            'tables' => [
                'assignment_submission_histories', 'assignment_submissions', 'assignment_unlock_dispensations',
                'submission_tp_scores', 'student_assessment_scores', 'student_grades', 'report_cards',
            ],
        ],
        'UJIAN_LIVE' => [
            'label' => 'Ujian Live & Kuesioner (hasil jawaban siswa)',
            'tables' => [
                'student_answers', 'live_exams', 'questionnaire_responses',
            ],
        ],
        'LOG_PERMINTAAN' => [
            'label' => 'Log Sinkron & Permintaan Reset Password',
            'tables' => [
                'data_sync_logs', 'password_reset_requests',
            ],
        ],
    ];

    /**
     * Bersihkan data berjalan (khusus development) agar siap simulasi ulang dari nol tanpa mengubah data master.
     */
    public function clearRunningData(Request $request)
    {
        if (!app()->environment(['local', 'development'])) {
            abort(403, 'Unauthorized action in production.');
        }

        $validated = $request->validate([
            'groups' => 'required|array|min:1',
            'groups.*' => 'string|in:' . implode(',', array_keys(self::RUNNING_DATA_GROUPS)),
            'confirm' => 'required|in:HAPUS',
        ], [
            'confirm.in' => 'Ketik HAPUS (huruf besar) untuk mengonfirmasi.',
            'groups.required' => 'Pilih minimal satu kelompok data yang akan dibersihkan.',
        ]);

        $deleted = [];
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        try {
            foreach ($validated['groups'] as $group) {
                foreach (self::RUNNING_DATA_GROUPS[$group]['tables'] as $table) {
                    if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
                        continue;
                    }
                    $deleted[$table] = \Illuminate\Support\Facades\DB::table($table)->delete();
                }
            }
        } finally {
            \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
        }

        // Paksa sistem membangkitkan ulang sesi KBM harian & jadwal
        for ($i = -45; $i <= 45; $i++) {
            Cache::forget('kbm_generated_' . now()->addDays($i)->toDateString());
        }
        for ($i = 0; $i < 7; $i++) {
            Cache::forget('jp_schedules_today_' . $i);
        }

        $total = array_sum($deleted);
        $detail = collect($deleted)->filter()->map(fn ($n, $t) => "{$t}: {$n}")->implode(', ');

        return back()->with('success', "Data berjalan dibersihkan ({$total} baris)." . ($detail ? " Rincian: {$detail}." : ' Tidak ada data yang perlu dihapus.'));
    }

    public function bypassScan($id)
    {
        if (!app()->environment(['local', 'development'])) {
            abort(403, 'Unauthorized action in production.');
        }

        $session = \App\Models\KbmSession::findOrFail($id);

        // Find the first student in this class
        $siswa = \App\Models\Student::where('id_kelas', $session->id_kelas)->first();
        if (!$siswa) {
            return back()->with('error', 'Tidak ada siswa terdaftar di kelas ini untuk simulasi scan.');
        }

        // Cari semua sesi dalam blok yang sama
        $blockSessions = \App\Models\KbmSession::where('tanggal', $session->tanggal)
            ->where('id_kelas', $session->id_kelas)
            ->where('id_mapel', $session->id_mapel)
            ->where('id_guru_terjadwal', $session->id_guru_terjadwal)
            ->get();

        foreach ($blockSessions as $bSession) {
            $bSession->status_sesi = 'AKTIF';
            $bSession->status_guru = 'HADIR';
            $bSession->waktu_scan_masuk = now();
            $bSession->save();

            // Inisialisasi absensi semua siswa di kelas ini sebagai default HADIR
            $studentsInClass = \App\Models\Student::where('id_kelas', $bSession->id_kelas)->get();
            foreach ($studentsInClass as $s) {
                \App\Models\StudentAttendance::updateOrCreate(
                    [
                        'id_kbm_session' => $bSession->id,
                        'id_siswa' => $s->id_siswa,
                    ],
                    [
                        'status' => 'HADIR',
                        'metode' => $s->id_siswa === $siswa->id_siswa ? 'SCAN_QR' : 'SYSTEM',
                        'waktu_presensi' => $s->id_siswa === $siswa->id_siswa ? now() : null,
                    ]
                );
            }
        }

        return back()->with('success', 'Simulasi scan berhasil! Sesi KBM diaktifkan untuk kelas ini.');
    }
}
