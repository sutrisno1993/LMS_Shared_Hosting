<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\AttendanceAnomaly;
use App\Models\Clas;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentDailyAttendance;
use App\Models\StudentDiscipline;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AttendanceReportController extends Controller
{
    /**
     * Laporan Kehadiran Siswa 2 Dimensi:
     * 1. Kehadiran Harian (1 Hari = 1 Status, acuan utama Mode Sederhana & Rapor/BK)
     * 2. Kehadiran Per Sesi Pembelajaran (hanya sesi yang benar-benar dibuka/dimasuki Guru)
     * 3. Notifikasi Anomali Bolos Sesi (Hadir Harian / Sesi 1 -> Alfa di Sesi Berikutnya)
     */
    public function index(Request $request)
    {
        $now = Carbon::now();
        $bulan = (int) $request->input('bulan', $now->month);
        $tahun = (int) $request->input('tahun', $now->year);
        $idKelas = $request->input('id_kelas');

        $startDate = Carbon::create($tahun, $bulan, 1)->startOfMonth()->toDateString();
        $endDate = Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();

        $classes = Clas::where('is_active', true)
            ->orderBy('tingkat')
            ->orderBy('nama_kelas')
            ->get(['id_kelas', 'nama_kelas', 'shift_operasional']);

        $students = Student::with(['clas.waliKelas'])
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->when($idKelas, fn ($q) => $q->where('id_kelas', (int) $idKelas))
            ->orderBy('id_kelas')
            ->orderBy('nama_siswa')
            ->get();

        $studentIds = $students->pluck('id_siswa');

        // 1. Data Kehadiran Harian (student_daily_attendances) pada bulan terpilih
        $dailyRecords = StudentDailyAttendance::whereIn('id_siswa', $studentIds)
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->get()
            ->groupBy('id_siswa');

        // Catatan keterlambatan dari tabel student_disciplines sebagai pelengkap jika belum tercatat di daily
        $lateDisciplines = StudentDiscipline::whereIn('id_siswa', $studentIds)
            ->whereRaw("UPPER(kategori_kasus) = 'ABSENSI'")
            ->where('kasus_detail', 'TERLAMBAT DATANG')
            ->whereBetween('tanggal_tindakan', [$startDate, $endDate])
            ->get()
            ->groupBy('id_siswa');

        // 2. Data Kehadiran Per Sesi Pembelajaran (HANYA dari sesi KBM yang benar-benar dibuka Guru: AKTIF / SELESAI)
        $sessionRecords = StudentAttendance::whereIn('id_siswa', $studentIds)
            ->whereHas('session', function ($q) use ($startDate, $endDate) {
                $q->whereBetween('tanggal', [$startDate, $endDate])
                  ->whereIn('status_sesi', ['AKTIF', 'SELESAI']);
            })
            ->get()
            ->groupBy('id_siswa');

        // 3. Riwayat pembinaan Wali Kelas
        $disciplines = StudentDiscipline::whereIn('id_siswa', $studentIds)
            ->whereRaw("UPPER(kategori_kasus) = 'ABSENSI'")
            ->where('kasus_detail', '!=', 'TERLAMBAT DATANG')
            ->orderByDesc('tanggal_tindakan')
            ->get()
            ->groupBy('id_siswa');

        $dailyReport = [];
        $sessionReport = [];
        $totalKritis = 0;

        foreach ($students as $siswa) {
            $dRows = $dailyRecords->get($siswa->id_siswa, collect());
            $sRows = $sessionRecords->get($siswa->id_siswa, collect());
            $siswaDisciplines = $disciplines->get($siswa->id_siswa, collect());

            $dHadir = $dRows->where('status', 'HADIR')->count();
            $dSakit = $dRows->where('status', 'SAKIT')->count();
            $dIzin = $dRows->where('status', 'IZIN')->count();
            $dAlpa = $dRows->where('status', 'ALPA')->count();
            $dTelat = max(
                $dRows->where('is_terlambat', true)->count(),
                ($lateDisciplines->get($siswa->id_siswa)?->count() ?? 0)
            );
            $dTotal = $dRows->count();
            $dPct = $dTotal > 0 ? round(($dHadir / $dTotal) * 100) : 100;

            $statusPenanganan = 'AMAN';
            if ($dAlpa >= 5 && $siswaDisciplines->isEmpty()) {
                $statusPenanganan = 'BELUM_DITINDAK';
                $totalKritis++;
            } elseif ($dAlpa > 0 && $siswaDisciplines->isNotEmpty()) {
                $statusPenanganan = 'SUDAH_DITINDAK';
            } elseif ($dAlpa > 0) {
                $statusPenanganan = 'PERLU_DIPANTAU';
            }

            $waliHp = $siswa->clas?->waliKelas?->no_wa;
            if ($waliHp && strpos($waliHp, '0') === 0) {
                $waliHp = '62' . substr($waliHp, 1);
            }

            $dailyReport[] = [
                'id_siswa' => $siswa->id_siswa,
                'nis' => $siswa->nis,
                'nama_siswa' => $siswa->nama_siswa,
                'id_kelas' => $siswa->id_kelas,
                'kelas' => $siswa->clas?->nama_kelas ?? '-',
                'wali_kelas' => $siswa->clas?->waliKelas?->nama_guru ?? 'Belum Diatur',
                'no_hp_wali' => $waliHp,
                'hadir' => $dHadir,
                'terlambat' => $dTelat,
                'sakit' => $dSakit,
                'izin' => $dIzin,
                'alpa' => $dAlpa,
                'total_hari' => $dTotal,
                'pct_hadir' => $dPct,
                'status_penanganan' => $statusPenanganan,
                'riwayat_tindakan' => $siswaDisciplines->map(fn ($d) => [
                    'id' => $d->id,
                    'tanggal' => $d->tanggal_tindakan,
                    'tipe' => $d->tipe_tindakan,
                    'keterangan' => $d->keterangan,
                    'tindakan_lanjut' => $d->tindakan_lanjut,
                    'foto' => $d->foto_bukti,
                ])->values(),
            ];

            $sHadir = $sRows->where('status', 'HADIR')->count();
            $sSakit = $sRows->where('status', 'SAKIT')->count();
            $sIzin = $sRows->where('status', 'IZIN')->count();
            $sAlpa = $sRows->where('status', 'ALPA')->count();
            $sTotal = $sRows->count();
            $sPct = $sTotal > 0 ? round(($sHadir / $sTotal) * 100) : 100;

            $sessionReport[] = [
                'id_siswa' => $siswa->id_siswa,
                'nis' => $siswa->nis,
                'nama_siswa' => $siswa->nama_siswa,
                'id_kelas' => $siswa->id_kelas,
                'kelas' => $siswa->clas?->nama_kelas ?? '-',
                'hadir_sesi' => $sHadir,
                'sakit_sesi' => $sSakit,
                'izin_sesi' => $sIzin,
                'alpa_sesi' => $sAlpa,
                'total_sesi' => $sTotal,
                'pct_sesi' => $sPct,
            ];
        }

        usort($dailyReport, fn ($a, $b) => ($b['alpa'] <=> $a['alpa']) ?: strcmp($a['nama_siswa'], $b['nama_siswa']));
        usort($sessionReport, fn ($a, $b) => ($b['alpa_sesi'] <=> $a['alpa_sesi']) ?: strcmp($a['nama_siswa'], $b['nama_siswa']));

        $top3 = array_values(array_filter(array_slice($dailyReport, 0, 3), fn ($x) => $x['alpa'] > 0));

        // 4. Daftar Notifikasi Anomali Bolos Sesi
        $anomalies = AttendanceAnomaly::with(['student', 'clas', 'subject', 'teacher'])
            ->when($idKelas, fn ($q) => $q->where('id_kelas', (int) $idKelas))
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->orderBy('is_resolved')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'tanggal' => $a->tanggal?->format('Y-m-d'),
                'nama_siswa' => $a->student?->nama_siswa ?? '-',
                'nis' => $a->student?->nis ?? '-',
                'kelas' => $a->clas?->nama_kelas ?? '-',
                'mapel' => $a->subject?->nama_mapel ?? '-',
                'guru' => $a->teacher?->nama_guru ?? '-',
                'status_sebelumnya' => $a->status_sebelumnya,
                'deskripsi' => $a->deskripsi,
                'is_resolved' => (bool) $a->is_resolved,
                'resolved_note' => $a->resolved_note,
            ])->values();

        $missedAudit = app(\App\Services\MissedAttendanceAuditService::class)
            ->buildMonthlyAudit($bulan, $tahun, $idKelas ? (int) $idKelas : null);

        $initialTab = strtoupper((string) $request->input('tab', 'HARIAN'));
        if (!in_array($initialTab, ['HARIAN', 'SESI', 'ANOMALI', 'KELEWAT'], true)) {
            $initialTab = 'HARIAN';
        }

        return Inertia::render('Admin/AttendanceReport', [
            'operationMode' => AppSetting::current()->operation_mode ?? 'PRO',
            'initialTab' => $initialTab,
            'filters' => [
                'bulan' => $bulan,
                'tahun' => $tahun,
                'id_kelas' => $idKelas ? (int) $idKelas : '',
            ],
            'classes' => $classes,
            'dailyReport' => $dailyReport,
            'sessionReport' => $sessionReport,
            'anomalies' => $anomalies,
            'missedAudit' => $missedAudit,
            'summary' => [
                'totalKritis' => $totalKritis,
                'unresolvedAnomalies' => $anomalies->where('is_resolved', false)->count(),
                'top3' => $top3,
            ],
        ]);
    }

    public function resolveAnomaly(Request $request, $id)
    {
        $anomaly = AttendanceAnomaly::findOrFail($id);
        $anomaly->update([
            'is_resolved' => true,
            'resolved_note' => $request->input('resolved_note', 'Ditandai selesai oleh Admin'),
        ]);

        return redirect()->back()->with('success', 'Notifikasi anomali kehadiran telah ditandai selesai.');
    }
}
