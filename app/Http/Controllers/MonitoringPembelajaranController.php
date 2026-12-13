<?php

namespace App\Http\Controllers;

use App\Models\Subject;
use App\Models\Teacher;
use App\Services\GradingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class MonitoringPembelajaranController extends Controller
{
    public function __construct(protected GradingService $gradingService) {}

    /**
     * Monitoring Pembelajaran & Nilai — Akun Wali Kelas (Read-Only, khusus kelas perwaliannya).
     */
    public function walikelasIndex(Request $request)
    {
        $user = Auth::user();
        $filters = $request->only([
            'academic_year',
            'semester',
            'id_mapel',
            'id_guru',
            'status_kelengkapan',
            'drill_kelas',
            'drill_mapel',
        ]);

        $dashboard = $this->gradingService->buildMonitoringDashboard($filters, $user, 'WALIKELAS');
        $homeroomId = $dashboard['allowed_classes'][0]['id_kelas'] ?? null;

        return Inertia::render('Monitoring/PembelajaranNilai', [
            'dashboard' => $dashboard,
            'filters' => array_merge($filters, ['id_kelas' => $homeroomId]),
            'subjects' => Subject::where('is_active', true)->orderBy('nama_mapel')->get(['id_mapel', 'nama_mapel']),
            'teachers' => Teacher::where('is_active', true)->orderBy('nama_guru')->get(['id_guru', 'nama_guru']),
            'baseUrl' => '/walikelas/monitoring-pembelajaran',
            'exportUrl' => '/walikelas/monitoring-pembelajaran/export',
        ]);
    }

    /**
     * Monitoring Pembelajaran & Nilai — Akun Admin Kurikulum (Read-Only, sesuai cakupan izin server-side).
     */
    public function adminIndex(Request $request)
    {
        $user = Auth::user();
        $filters = $request->only([
            'academic_year',
            'semester',
            'id_kelas',
            'id_mapel',
            'id_guru',
            'status_kelengkapan',
            'drill_kelas',
            'drill_mapel',
        ]);

        $dashboard = $this->gradingService->buildMonitoringDashboard($filters, $user, 'ADMIN');
        $isTeacherRoute = $request->is('guru/*');

        return Inertia::render('Monitoring/PembelajaranNilai', [
            'dashboard' => $dashboard,
            'filters' => $filters,
            'subjects' => Subject::where('is_active', true)->orderBy('nama_mapel')->get(['id_mapel', 'nama_mapel']),
            'teachers' => Teacher::where('is_active', true)->orderBy('nama_guru')->get(['id_guru', 'nama_guru']),
            'baseUrl' => $isTeacherRoute ? '/guru/monitoring-kurikulum' : '/admin/monitoring-pembelajaran',
            'exportUrl' => $isTeacherRoute ? '/guru/monitoring-kurikulum/export' : '/admin/monitoring-pembelajaran/export',
        ]);
    }

    /**
     * Ekspor CSV/Excel Rekap Monitoring dengan aturan hitung & otorisasi yang 100% sama dengan layar.
     */
    public function exportWalikelas(Request $request)
    {
        return $this->streamCsvExport($request, 'WALIKELAS');
    }

    public function exportAdmin(Request $request)
    {
        return $this->streamCsvExport($request, 'ADMIN');
    }

    protected function streamCsvExport(Request $request, string $scopeMode)
    {
        $user = Auth::user();
        $filters = $request->only([
            'academic_year',
            'semester',
            'id_kelas',
            'id_mapel',
            'id_guru',
            'status_kelengkapan',
            'drill_kelas',
            'drill_mapel',
        ]);

        // Memakai layanan agregasi & pemeriksaan otorisasi yang sama persis dengan halaman layar
        $dashboard = $this->gradingService->buildMonitoringDashboard($filters, $user, $scopeMode);

        $filename = 'monitoring_pembelajaran_nilai_' . strtolower($scopeMode) . '_' . date('Ymd_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($dashboard) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Metadata laporan (periode, versi kebijakan, waktu data, status)
            fputcsv($out, ['LAPORAN MONITORING PEMBELAJARAN & NILAI (BACA-SAJA)']);
            fputcsv($out, [
                'Tahun Ajaran', $dashboard['academic_year'],
                'Semester', $dashboard['semester'],
                'Versi Kebijakan', $dashboard['policy_version'],
                'Waktu Data', $dashboard['generated_at'],
            ]);
            fputcsv($out, []);

            if (!empty($dashboard['drilldown'])) {
                $d = $dashboard['drilldown'];
                fputcsv($out, ["DETAIL SISWA x TP — {$d['nama_kelas']} — {$d['nama_mapel']} (Guru: {$d['nama_guru']})"]);
                $header = ['No', 'NIS', 'Nama Siswa', 'Tugas Wajib Dikumpul', 'Rata-rata Sumatif Mapel', 'Status Kelengkapan'];
                foreach ($d['tps'] as $tp) {
                    $header[] = "{$tp['kode_tp']} (Nilai)";
                    $header[] = "{$tp['kode_tp']} (Status)";
                }
                fputcsv($out, $header);

                foreach ($d['students'] as $idx => $st) {
                    $line = [
                        $idx + 1,
                        $st['nis'],
                        $st['nama_siswa'],
                        "{$st['mandatory_submitted']}/{$st['mandatory_total']}",
                        $st['rata_tp'] !== null ? $st['rata_tp'] : 'Belum dinilai',
                        $st['label_status_mapel'],
                    ];
                    foreach ($st['tps'] as $tpRow) {
                        $line[] = $tpRow['nilai'] !== null ? $tpRow['nilai'] : 'Belum dinilai';
                        $line[] = "{$tpRow['label_kelengkapan']} ({$tpRow['kompetensi_status']})";
                    }
                    fputcsv($out, $line);
                }
            } else {
                fputcsv($out, [
                    'No',
                    'Kelas',
                    'Mata Pelajaran',
                    'Guru Pengampu',
                    'Jml Siswa',
                    'CP / TP',
                    'Slot Sumatif (Publikasi/Target)',
                    'Aktivitas Kumpul (Pembilang/Penyebut)',
                    'Persen Kumpul (%)',
                    'Terlambat',
                    'Perlu Perbaikan',
                    'Penilaian Sumatif (Dinilai/Wajib)',
                    'Menunggu Penilaian',
                    'Rata-rata Kelas',
                    'Status Rata-rata',
                    'TP Tercapai',
                    'TP Perlu Penguatan',
                    'TP Belum Cukup Bukti',
                ]);

                foreach ($dashboard['rows'] as $idx => $r) {
                    fputcsv($out, [
                        $idx + 1,
                        $r['nama_kelas'],
                        $r['nama_mapel'],
                        $r['nama_guru'],
                        $r['jumlah_siswa'],
                        "{$r['jumlah_cp']} CP / {$r['jumlah_tp']} TP",
                        "{$r['published_sumatif_slots']}/{$r['target_slot_sumatif']}",
                        $r['aktivitas']['has_tasks'] ? "{$r['aktivitas']['submitted']}/{$r['aktivitas']['total_pairs']}" : 'Belum ada tugas',
                        $r['aktivitas']['persen'] !== null ? $r['aktivitas']['persen'] : 'Belum ada tugas',
                        $r['aktivitas']['terlambat'],
                        $r['aktivitas']['perlu_perbaikan'],
                        $r['penilaian']['has_sumatif'] ? "{$r['penilaian']['graded']}/{$r['penilaian']['total_pairs']}" : 'Belum ada tugas',
                        $r['penilaian']['menunggu_penilaian'],
                        $r['penilaian']['rata_kelas'] !== null ? $r['penilaian']['rata_kelas'] : '-',
                        $r['penilaian']['status_rata'],
                        $r['kompetensi']['tercapai'],
                        $r['kompetensi']['perlu_penguatan'],
                        $r['kompetensi']['belum_cukup_bukti'],
                    ]);
                }
            }

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }
}
