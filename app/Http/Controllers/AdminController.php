<?php

namespace App\Http\Controllers;

use App\Models\JpSchedule;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    /**
     * Tampilkan Dashboard Admin
     */
    public function dashboard()
    {
        $today = \Carbon\Carbon::today()->toDateString();

        // -------------------------------------------------------------
        // 1. DATA HARI INI (Untuk Panel Atas & Live KBM)
        // -------------------------------------------------------------
        $kbmHariIni = \App\Models\KbmSession::with(['clas', 'subject', 'guruAktual'])
            ->where('tanggal', $today)
            ->get();

        $operationMode = \App\Models\AppSetting::current()->operation_mode ?? 'PRO';

        $stats = [
            'total_sesi' => $operationMode === 'SIMPLE'
                ? $kbmHariIni->whereIn('status_sesi', ['AKTIF', 'SELESAI'])->count()
                : $kbmHariIni->count(),
            'hadir' => $kbmHariIni->where('status_guru', 'HADIR')->count(),
            'terlambat' => $kbmHariIni->where('status_guru', 'TERLAMBAT')->count(),
            'alpa' => $kbmHariIni->where('status_guru', 'ALPA')->count(),
            'pending' => $kbmHariIni->where('status_guru', 'PENDING')->count(),
            'aktif_sekarang' => $kbmHariIni->where('status_sesi', 'AKTIF')->count(),
            'selesai_hari_ini' => $kbmHariIni->where('status_sesi', 'SELESAI')->count(),
            'total_jp_hari_ini' => (int) $kbmHariIni->whereIn('status_sesi', ['AKTIF', 'SELESAI'])->sum(fn ($s) => $s->jumlah_jp ?? 1),
        ];

        // Dapatkan jadwal JP untuk hari ini
        $dayIndex = \Carbon\Carbon::parse($today)->dayOfWeek;
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $hariEnum = $days[$dayIndex];
        $jpSchedules = \App\Models\JpSchedule::where('hari', $hariEnum)->get();

        $liveKbm = $kbmHariIni
            ->filter(fn ($s) => $operationMode !== 'SIMPLE' || in_array($s->status_sesi, ['AKTIF', 'SELESAI'], true))
            ->map(function($session) use ($jpSchedules) {
                $waktu = '-';
                $jamLabel = $session->jam_ke ?? '-';

                if ($session->jam_ke === null || $session->mode_sesi === 'SIMPLE') {
                    $jamLabel = ($session->jumlah_jp ?? 1) . ' JP';
                    $in = $session->waktu_scan_masuk ? $session->waktu_scan_masuk->format('H:i') : '-';
                    $out = $session->waktu_scan_keluar ? $session->waktu_scan_keluar->format('H:i') : 'Aktif';
                    $waktu = $in . ' - ' . $out;
                } elseif ($session->clas) {
                    $shift = $session->clas->shift_operasional;
                    $jp = $jpSchedules->where('shift', $shift)->where('jam_ke', $session->jam_ke)->first();
                    if ($jp && $jp->waktu_mulai && $jp->waktu_selesai) {
                        $start = \Carbon\Carbon::parse($jp->waktu_mulai)->format('H:i');
                        $end = \Carbon\Carbon::parse($jp->waktu_selesai)->format('H:i');
                        $waktu = $start . ' - ' . $end;
                    }
                }

                return [
                    'id' => $session->id,
                    'kelas' => $session->clas ? $session->clas->nama_kelas : '-',
                    'id_kelas' => $session->id_kelas,
                    'mapel' => $session->subject ? $session->subject->nama_mapel : '-',
                    'guru' => $session->guruAktual ? $session->guruAktual->nama_guru : '-',
                    'no_wa' => $session->guruAktual ? $session->guruAktual->no_wa : null,
                    'jam_ke' => $jamLabel,
                    'waktu' => $waktu,
                    'status' => ($session->mode_sesi === 'SIMPLE' && $session->status_sesi === 'AKTIF') ? 'AKTIF' : $session->status_guru,
                    'scan_masuk' => $session->waktu_scan_masuk ? $session->waktu_scan_masuk->format('H:i') : '-',
                    'materi_log' => $session->materi_log,
                    'foto_selfie' => $session->foto_selfie,
                    'latitude' => $session->latitude,
                    'longitude' => $session->longitude,
                ];
            })->sortBy('jam_ke')->values();

        // -------------------------------------------------------------
        // 2. GRAFIK 7 HARI TERAKHIR (chartDays)
        // -------------------------------------------------------------
        $chartDays = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = \Carbon\Carbon::today()->subDays($i);
            $sessions = \App\Models\KbmSession::where('tanggal', $date->toDateString())->get();
            $chartDays[] = [
                'label' => $i === 0 ? 'Hari Ini' : $date->translatedFormat('D'),
                'hadir' => $sessions->where('status_guru', 'HADIR')->count(),
                'terlambat' => $sessions->where('status_guru', 'TERLAMBAT')->count(),
                'alpa' => $sessions->where('status_guru', 'ALPA')->count(),
            ];
        }

        // -------------------------------------------------------------
        // 3. REKAPITULASI BULAN BERJALAN (Progress & Performa Guru)
        // -------------------------------------------------------------
        $startOfMonth = \Carbon\Carbon::now()->startOfMonth()->toDateString();
        $endOfMonth = \Carbon\Carbon::now()->endOfMonth()->toDateString();

        $kbmBulanIni = \App\Models\KbmSession::with('guruAktual')
            ->whereBetween('tanggal', [$startOfMonth, $endOfMonth])
            ->where('status_guru', '!=', 'PENDING') // Hanya yang sudah dieksekusi (atau seharusnya dieksekusi)
            ->get();

        $totalBulanIni = $kbmBulanIni->count();
        $progressBars = [];
        if ($totalBulanIni > 0) {
            $progressBars = [
                ['label' => 'Hadir', 'pct' => round(($kbmBulanIni->where('status_guru', 'HADIR')->count() / $totalBulanIni) * 100, 1), 'color' => '#22C55E'],
                ['label' => 'Terlambat', 'pct' => round(($kbmBulanIni->where('status_guru', 'TERLAMBAT')->count() / $totalBulanIni) * 100, 1), 'color' => '#F59E0B'],
                ['label' => 'Alpa', 'pct' => round(($kbmBulanIni->where('status_guru', 'ALPA')->count() / $totalBulanIni) * 100, 1), 'color' => '#EF4444'],
            ];
        }

        // Kelompokkan per Guru untuk tabel performa (Diurutkan dari Persentase Hadir Terendah)
        $guruPerforma = $kbmBulanIni->groupBy('id_guru_aktual')->map(function($sessions, $id_guru) {
            $total = $sessions->count();
            $hadir = $sessions->where('status_guru', 'HADIR')->count();
            $terlambat = $sessions->where('status_guru', 'TERLAMBAT')->count();
            $alpa = $sessions->where('status_guru', 'ALPA')->count();
            $pct = $total > 0 ? round(($hadir / $total) * 100) : 0;
            
            $guruName = $sessions->first()->guruAktual ? $sessions->first()->guruAktual->nama_guru : 'Guru Tidak Ditemukan';

            return [
                'nama' => $guruName,
                'total' => $total,
                'hadir' => $hadir,
                'terlambat' => $terlambat,
                'alpa' => $alpa,
                'pct' => $pct
            ];
        })->values()->sortBy('pct')->take(20)->values(); // Ambil 20 guru performa terendah

        $classes = \App\Models\Clas::orderBy('nama_kelas')->get();

        // -------------------------------------------------------------
        // 4. MONITORING KUALITAS KBM & ASESMEN GURU (BARU)
        // -------------------------------------------------------------
        
        // A. Guru yang mengajar mapel di kelas, tapi mapel tsb BELUM memiliki Perangkat Tujuan Pembelajaran (TP Global)
        $noTpMapping = \App\Models\ClassSubject::with(['clas', 'subject', 'guruMutlak'])
            ->whereNotNull('id_guru_mutlak')
            ->get()
            ->filter(function ($cs) {
                $hasTp = \App\Models\LearningObjective::where(function ($q) use ($cs) {
                    $q->where('id_mapel', $cs->id_mapel)
                        ->orWhereHas('cp', fn ($cq) => $cq->where('id_mapel', $cs->id_mapel));
                })->exists();
                return !$hasTp;
            })
            ->map(function ($cs) {
                return [
                    'nama_guru' => $cs->guruMutlak->nama_guru ?? 'Unknown',
                    'nama_kelas' => $cs->clas->nama_kelas ?? '—',
                    'nama_mapel' => $cs->subject->nama_mapel ?? '—',
                    'no_wa' => $cs->guruMutlak->no_wa ?? null,
                ];
            })->values()->toArray();

        // B. TP yang sudah ada di Perangkat, tapi belum memiliki satu pun penilaian/nilai siswa
        $emptyGrades = \App\Models\LearningObjective::with(['teacher', 'subject', 'classes', 'cp.subject'])
            ->get()
            ->filter(function ($tp) {
                $hasTaskGrade = \App\Models\AssignmentSubmission::where('status', 'DINILAI')
                    ->whereNotNull('nilai')
                    ->whereHas('assignment', fn ($aq) => $aq->where('id_tp', $tp->id_tp))
                    ->exists();
                $hasNewGrade = \App\Models\Assessment::whereHas('learningObjectives', function ($query) use ($tp) {
                    $query->where('assessment_tp.id_tp', $tp->id_tp);
                })->whereHas('scores')->exists();
                $hasLegacyGrade = \App\Models\StudentGrade::where('id_tp', $tp->id_tp)->exists();
                return !($hasTaskGrade || $hasNewGrade || $hasLegacyGrade);
            })
            ->map(function ($tp) {
                return [
                    'nama_guru' => $tp->teacher->nama_guru ?? 'Perangkat Global',
                    'nama_kelas' => $tp->classes->pluck('nama_kelas')->implode(', ') ?: 'Semua Kelas',
                    'nama_mapel' => $tp->subject->nama_mapel ?? $tp->cp?->subject?->nama_mapel ?? '—',
                    'deskripsi_tp' => $tp->deskripsi_tp,
                    'no_wa' => $tp->teacher->no_wa ?? null,
                ];
            })->values()->toArray();

        $classSubjectsForInval = $operationMode === 'SIMPLE'
            ? \App\Models\ClassSubject::with(['clas:id_kelas,nama_kelas', 'subject:id_mapel,nama_mapel', 'guruMutlak:id_guru,nama_guru'])
                ->get()
                ->map(fn ($cs) => [
                    'id_class_subject' => $cs->id_class_subject,
                    'label' => ($cs->clas->nama_kelas ?? '-') . ' — ' . ($cs->subject->nama_mapel ?? '-') . ' (' . ($cs->durasi_jp ?? 1) . ' JP)',
                    'guru_utama' => $cs->guruMutlak->nama_guru ?? 'Belum diatur',
                ])
                ->sortBy('label')
                ->values()
            : [];

        $teachersForInval = $operationMode === 'SIMPLE'
            ? \App\Models\Teacher::where('is_active', true)->orderBy('nama_guru')->get(['id_guru', 'nama_guru', 'kode_guru'])
            : [];

        $auditTodayMonth = app(\App\Services\MissedAttendanceAuditService::class)
            ->buildMonthlyAudit((int) now()->month, (int) now()->year);

        $missedAttendanceSummary = [
            'today_info' => $auditTodayMonth['today_info'],
            'monthly_summary' => $auditTodayMonth['monthly_summary'],
        ];

        $pendingTeacherLeavesCount = \App\Models\TeacherLeaveRequest::where('status', 'PENDING')->count();
        $activeQuestionnaires = \App\Models\Questionnaire::where('is_active', true)->get(['id_questionnaire', 'judul', 'tipe']);

        $masterSetupChecklist = [
            ['step' => 1, 'label' => 'Master Mapel & KKM', 'href' => '/admin/mapel', 'count' => \App\Models\Subject::where('is_active', true)->count(), 'done' => \App\Models\Subject::where('is_active', true)->exists()],
            ['step' => 2, 'label' => 'Master Guru (Honorer & Struktural)', 'href' => '/admin/guru', 'count' => \App\Models\Teacher::where('is_active', true)->count(), 'done' => \App\Models\Teacher::where('is_active', true)->exists()],
            ['step' => 3, 'label' => 'Master Kelas & Wali Kelas', 'href' => '/admin/kelas', 'count' => \App\Models\Clas::where('is_active', true)->count(), 'done' => \App\Models\Clas::where('is_active', true)->exists()],
            ['step' => 4, 'label' => 'Alokasi Mengajar (Guru ↔ Mapel ↔ Kelas)', 'href' => '/admin/kurikulum-kelas', 'count' => \App\Models\ClassSubject::count(), 'done' => \App\Models\ClassSubject::exists()],
            ['step' => 5, 'label' => 'Data Siswa', 'href' => '/admin/siswa', 'count' => \App\Models\Student::count(), 'done' => \App\Models\Student::exists()],
            ['step' => 6, 'label' => 'Jadwal JP & Timetable', 'href' => '/admin/timetable', 'count' => \App\Models\Timetable::count(), 'done' => \App\Models\Timetable::exists()],
        ];

        $setting = \App\Models\AppSetting::current();
        $academicYear = $setting->academic_year ?? '2026/2027';
        $activeSemester = $setting->active_semester ?? 'GANJIL';
        $cpTpService = app(\App\Services\CpTpLearningService::class);
        $subjectMonitoring = $cpTpService->getSubjectCompletionSummary($academicYear, $activeSemester);
        $missingProductiveCpClaims = $cpTpService
            ->getMissingProductiveCpClaims(null, $academicYear, $activeSemester)
            ->values()
            ->toArray();

        $giapSummary = [
            'total_siswa' => 0,
            'siswa_aktif' => 0,
            'total_sesi' => 0,
            'total_lulus' => 0,
            'rata_skor' => 0,
            'total_pelanggaran' => 0,
        ];
        try {
            $giapSummary = [
                'total_siswa' => \App\Models\Student::count(),
                'siswa_aktif' => \App\Models\StudentPracticeSession::distinct('id_siswa')->count('id_siswa'),
                'total_sesi' => \App\Models\StudentPracticeSession::count(),
                'total_lulus' => \App\Models\StudentPracticeSession::where('status', 'LULUS')->count(),
                'rata_skor' => round((float) (\App\Models\StudentPracticeSession::avg('skor') ?? 0), 1),
                'total_pelanggaran' => (int) \App\Models\StudentPracticeSession::sum('pelanggaran_count'),
            ];
        } catch (\Throwable $e) {
            // Keep safe fallback if migration not yet run
        }

        return Inertia::render('Admin/Dashboard', [
            'stats' => $stats,
            'live_kbm' => $liveKbm,
            'chartDays' => $chartDays,
            'progressBars' => $progressBars,
            'guruPerforma' => $guruPerforma,
            'tanggal_hari_ini' => \Carbon\Carbon::today()->translatedFormat('l, d F Y'),
            'classes' => $classes,
            'no_tp_mapping' => $noTpMapping,
            'empty_grades' => $emptyGrades,
            'missing_productive_cp_claims' => $missingProductiveCpClaims,
            'operationMode' => $operationMode,
            'classSubjectsForInval' => $classSubjectsForInval,
            'teachersForInval' => $teachersForInval,
            'missedAttendanceSummary' => $missedAttendanceSummary,
            'pendingTeacherLeavesCount' => $pendingTeacherLeavesCount,
            'activeQuestionnaires' => $activeQuestionnaires,
            'masterSetupChecklist' => $masterSetupChecklist,
            'subjectMonitoring' => $subjectMonitoring,
            'academicYear' => $academicYear,
            'activeSemester' => $activeSemester,
            'giapSummary' => $giapSummary,
        ]);
    }

    public function downloadTemplateSiswa()
    {
        $headers = [
            'Content-type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename=template_import_siswa.csv',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0'
        ];

        $columns = ['NIS', 'NISN', 'Nama Siswa', 'Nama Kelas'];

        $callback = function() use($columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            fputcsv($file, ['20231001', '0012345678', 'Ahmad Budi Santoso', '10 TKJ 1']);
            fputcsv($file, ['20231002', '0012345679', 'Siti Aminah', '10 TKJ 1']);
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Tampilkan Manajemen Jadwal JP
     */
    public function jadwalJp()
    {
        $schedules = JpSchedule::orderBy('shift')
            ->orderByRaw("FIELD(hari, 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU')")
            ->orderBy('waktu_mulai')
            ->get()
            ->groupBy(['shift', 'hari']);

        return Inertia::render('Admin/JadwalJp', [
            'schedules' => $schedules
        ]);
    }

    /**
     * Update Jadwal JP
     */
    public function updateJadwalJp(Request $request)
    {
        $request->validate([
            'schedules' => 'required|array',
            'schedules.*.id' => 'required|exists:jp_schedules,id',
            'schedules.*.waktu_mulai' => 'required|date_format:H:i:s',
            'schedules.*.waktu_selesai' => 'required|date_format:H:i:s',
        ]);

        DB::beginTransaction();
        try {
            foreach ($request->schedules as $item) {
                JpSchedule::where('id', $item['id'])->update([
                    'waktu_mulai' => $item['waktu_mulai'],
                    'waktu_selesai' => $item['waktu_selesai'],
                ]);
            }
            DB::commit();

            for ($d = 0; $d <= 6; $d++) {
                \Illuminate\Support\Facades\Cache::forget('jp_schedules_today_' . $d);
            }

            return redirect()->back()->with('success', 'Jadwal JP berhasil diperbarui!');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal memperbarui jadwal: ' . $e->getMessage());
        }
    }
    /**
     * Tampilkan Manajemen Wali Kelas
     */
    public function waliKelas()
    {
        $classes = \App\Models\Clas::with('waliKelas')->orderBy('tingkat')->orderBy('nama_kelas')->get();
        $teachers = \App\Models\Teacher::orderBy('nama_guru')->get();

        return Inertia::render('Admin/WaliKelas', [
            'classes' => $classes,
            'teachers' => $teachers
        ]);
    }

    /**
     * Update penugasan wali kelas
     */
    public function updateWaliKelas(Request $request)
    {
        $request->validate([
            'id_kelas' => 'required|exists:classes,id_kelas',
            'id_guru_wali' => [
                'nullable',
                'exists:teachers,id_guru',
                Rule::unique('classes', 'id_guru_wali')->ignore($request->id_kelas, 'id_kelas')
            ],
        ], [
            'id_guru_wali.unique' => 'Guru ini sudah ditugaskan sebagai wali di kelas lain!'
        ]);

        \App\Models\Clas::where('id_kelas', $request->id_kelas)->update([
            'id_guru_wali' => $request->id_guru_wali
        ]);

        return redirect()->back()->with('success', 'Wali kelas berhasil ditugaskan!');
    }

    /**
     * Reset semua penugasan wali kelas
     */
    public function resetAllWaliKelas()
    {
        \App\Models\Clas::query()->update([
            'id_guru_wali' => null
        ]);

        return redirect()->back()->with('success', 'Seluruh penugasan wali kelas berhasil direset!');
    }

    /**
     * Update konfigurasi CCTV kelas
     */
    public function updateClassCctv(Request $request)
    {
        $request->validate([
            'id_kelas' => 'required|exists:classes,id_kelas',
            'cctv_type' => 'required|in:NONE,STREAM,IFRAME',
            'cctv_url' => 'nullable|string',
            'cctv_verification_code' => 'nullable|string|max:100',
        ]);

        \App\Models\Clas::where('id_kelas', $request->id_kelas)->update([
            'cctv_type' => $request->cctv_type,
            'cctv_url' => $request->cctv_url,
            'cctv_verification_code' => $request->cctv_verification_code,
        ]);

        return redirect()->back()->with('success', 'Pengaturan CCTV kelas berhasil diperbarui!');
    }

    /**
     * Tampilkan Data Siswa
     */
    public function siswaIndex(Request $request)
    {
        $query = \App\Models\Student::with('clas');
        
        if ($request->filled('id_kelas')) {
            $query->where('id_kelas', $request->id_kelas);
        }
        
        $students = $query->orderBy('nama_siswa')->paginate(50)->withQueryString();
        $classes = \App\Models\Clas::orderBy('nama_kelas')->get();

        $mutationMonth = (int) $request->input('bulan', now()->month);
        $mutationYear = (int) $request->input('tahun', now()->year);

        $rawMutations = \App\Models\StudentMutation::with('student')
            ->whereYear('tanggal_mutasi', $mutationYear)
            ->whereMonth('tanggal_mutasi', $mutationMonth)
            ->orderByDesc('tanggal_mutasi')
            ->orderByDesc('id')
            ->get();

        $monthlyMutations = $rawMutations->map(function ($m) {
            return [
                'id' => $m->id,
                'id_siswa' => $m->id_siswa,
                'nis' => $m->student?->nis ?? '-',
                'nisn' => $m->student?->nisn ?? '-',
                'nama_siswa' => $m->student?->nama_siswa ?? 'Siswa Terhapus',
                'tipe' => $m->tipe,
                'kategori' => $m->kategori,
                'tanggal_mutasi' => $m->tanggal_mutasi ? $m->tanggal_mutasi->format('Y-m-d') : '-',
                'nama_kelas' => $m->nama_kelas ?: '-',
                'alasan' => $m->alasan,
                'sekolah_asal_tujuan' => $m->sekolah_asal_tujuan,
                'nomor_surat' => $m->nomor_surat,
                'file_surat' => $m->file_surat,
            ];
        })->values();

        $monthlyRecap = [
            'bulan' => $mutationMonth,
            'tahun' => $mutationYear,
            'masuk_total' => $rawMutations->where('tipe', 'MASUK')->count(),
            'masuk_baru' => $rawMutations->where('kategori', 'SISWA_BARU')->count(),
            'masuk_pindahan' => $rawMutations->where('kategori', 'PINDAHAN_MASUK')->count(),
            'keluar_total' => $rawMutations->where('tipe', 'KELUAR')->count(),
            'keluar_mengundurkan_diri' => $rawMutations->where('kategori', 'MENGUNDURKAN_DIRI')->count(),
            'keluar_pindah' => $rawMutations->where('kategori', 'PINDAH_SEKOLAH')->count(),
            'keluar_dikeluarkan' => $rawMutations->where('kategori', 'DIKELUARKAN')->count(),
            'total_siswa_aktif' => \App\Models\Student::count(),
        ];

        $exitedStudents = \App\Models\Student::withoutGlobalScope('active')
            ->with('clas')
            ->where('status_siswa', '!=', 'AKTIF')
            ->orderByDesc('tanggal_keluar')
            ->orderBy('nama_siswa')
            ->get()
            ->map(function ($s) {
                return [
                    'id_siswa' => $s->id_siswa,
                    'nis' => $s->nis,
                    'nisn' => $s->nisn,
                    'nama_siswa' => $s->nama_siswa,
                    'status_siswa' => $s->status_siswa,
                    'kelas_terakhir' => $s->kelas_terakhir ?: ($s->clas?->nama_kelas ?? '-'),
                    'tanggal_keluar' => $s->tanggal_keluar ? $s->tanggal_keluar->format('Y-m-d') : '-',
                    'alasan_keluar' => $s->alasan_keluar,
                    'sekolah_tujuan' => $s->sekolah_tujuan,
                    'nomor_surat_keluar' => $s->nomor_surat_keluar,
                    'file_surat_keluar' => $s->file_surat_keluar,
                ];
            })
            ->values();

        return Inertia::render('Admin/Siswa', [
            'students' => $students,
            'classes' => $classes,
            'filters' => [
                'id_kelas' => $request->input('id_kelas', ''),
                'bulan' => $mutationMonth,
                'tahun' => $mutationYear,
            ],
            'monthlyMutations' => $monthlyMutations,
            'monthlyRecap' => $monthlyRecap,
            'exitedStudents' => $exitedStudents,
        ]);
    }

    /**
     * Simpan Siswa Baru / Pindahan Masuk Secara Manual (Tercatat di Rekap Mutasi Masuk)
     */
    public function storeSiswa(Request $request)
    {
        $validated = $request->validate([
            'nis' => 'required|string|max:20|unique:students,nis',
            'nisn' => 'nullable|string|max:20|unique:students,nisn',
            'nama_siswa' => 'required|string|max:255',
            'id_kelas' => 'required|exists:classes,id_kelas',
            'jenis_masuk' => 'nullable|in:SISWA_BARU,PINDAHAN_MASUK',
            'tanggal_masuk' => 'nullable|date',
            'asal_sekolah' => 'nullable|string|max:255',
            'nomor_surat' => 'nullable|string|max:150',
            'file_surat' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $jenisMasuk = $validated['jenis_masuk'] ?? 'SISWA_BARU';
        $tanggalMasuk = $validated['tanggal_masuk'] ?? now()->toDateString();
        $filePath = $this->uploadMutationLetter($request->file('file_surat'), 'masuk_' . $validated['nis']);
        $kelas = \App\Models\Clas::find($validated['id_kelas']);

        DB::transaction(function () use ($validated, $jenisMasuk, $tanggalMasuk, $filePath, $kelas) {
            $siswa = \App\Models\Student::create([
                'nis' => $validated['nis'],
                'nisn' => $validated['nisn'] ?? null,
                'nama_siswa' => $validated['nama_siswa'],
                'id_kelas' => $validated['id_kelas'],
                'status_siswa' => 'AKTIF',
                'tanggal_masuk' => $tanggalMasuk,
                'jenis_masuk' => $jenisMasuk,
                'asal_sekolah' => $validated['asal_sekolah'] ?? null,
            ]);

            \App\Models\StudentMutation::create([
                'id_siswa' => $siswa->id_siswa,
                'tipe' => 'MASUK',
                'kategori' => $jenisMasuk,
                'tanggal_mutasi' => $tanggalMasuk,
                'nama_kelas' => $kelas?->nama_kelas,
                'alasan' => $jenisMasuk === 'PINDAHAN_MASUK' ? 'Mutasi / Pindahan Masuk' : 'Penerimaan Siswa Baru',
                'sekolah_asal_tujuan' => $validated['asal_sekolah'] ?? null,
                'nomor_surat' => $validated['nomor_surat'] ?? null,
                'file_surat' => $filePath,
                'dicatat_oleh' => auth()->id(),
            ]);
        });

        return redirect()->back()->with('success', 'Siswa berhasil ditambahkan dan tercatat dalam rekap siswa masuk!');
    }

    /**
     * Perbarui Data Siswa Secara Manual
     */
    public function updateSiswa(Request $request, $id)
    {
        $siswa = \App\Models\Student::findOrFail($id);

        $request->validate([
            'nis' => 'required|string|max:20|unique:students,nis,' . $id . ',id_siswa',
            'nisn' => 'nullable|string|max:20|unique:students,nisn,' . $id . ',id_siswa',
            'nama_siswa' => 'required|string|max:255',
            'id_kelas' => 'required|exists:classes,id_kelas',
        ]);

        $siswa->update([
            'nis' => $request->nis,
            'nisn' => $request->nisn,
            'nama_siswa' => $request->nama_siswa,
            'id_kelas' => $request->id_kelas,
        ]);

        // Sinkronisasi data user jika akun user untuk siswa ini sudah dibuat
        $user = \App\Models\User::where('id_siswa', $siswa->id_siswa)->first();
        if ($user) {
            $studentDomain = \App\Models\AppSetting::current()->student_email_domain ?? 'smk11maret.sch.id';
            $user->update([
                'name' => $request->nama_siswa,
                'email' => ($request->nisn ?: $request->nis) . '@' . $studentDomain,
            ]);
        }

        return redirect()->back()->with('success', 'Data siswa berhasil diperbarui!');
    }

    /**
     * Pindahkan / Naikkan Kelas Siswa Secara Massal
     */
    public function bulkMoveSiswa(Request $request)
    {
        $validated = $request->validate([
            'source_kelas_id' => 'nullable|exists:classes,id_kelas',
            'target_kelas_id' => 'required|exists:classes,id_kelas',
            'student_ids' => 'nullable|array',
            'student_ids.*' => 'exists:students,id_siswa',
        ]);

        if (!empty($validated['student_ids'])) {
            $count = \App\Models\Student::whereIn('id_siswa', $validated['student_ids'])
                ->update(['id_kelas' => $validated['target_kelas_id']]);
        } elseif (!empty($validated['source_kelas_id'])) {
            if ((int) $validated['source_kelas_id'] === (int) $validated['target_kelas_id']) {
                return redirect()->back()->with('error', 'Kelas asal dan kelas tujuan tidak boleh sama.');
            }
            $count = \App\Models\Student::where('id_kelas', $validated['source_kelas_id'])
                ->update(['id_kelas' => $validated['target_kelas_id']]);
        } else {
            return redirect()->back()->with('error', 'Pilih siswa atau kelas asal yang ingin dipindahkan.');
        }

        return redirect()->back()->with('success', "Berhasil memindahkan {$count} siswa ke kelas tujuan!");
    }

    /**
     * Proses Siswa Keluar / Mengundurkan Diri / Pindah Sekolah / Dikeluarkan (Beserta Alasan & Upload Surat)
     */
    public function exitSiswa(Request $request, $id)
    {
        $siswa = \App\Models\Student::with('clas')->findOrFail($id);

        $validated = $request->validate([
            'kategori_keluar' => 'required|in:MENGUNDURKAN_DIRI,PINDAH_SEKOLAH,DIKELUARKAN',
            'tanggal_keluar' => 'required|date',
            'alasan_keluar' => 'required|string|max:1000',
            'sekolah_tujuan' => 'nullable|string|max:255',
            'nomor_surat' => 'nullable|string|max:150',
            'file_surat' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $filePath = $this->uploadMutationLetter($request->file('file_surat'), 'keluar_' . $siswa->nis);
        $namaKelasTerakhir = $siswa->clas?->nama_kelas;

        DB::transaction(function () use ($siswa, $validated, $filePath, $namaKelasTerakhir) {
            $siswa->update([
                'status_siswa' => $validated['kategori_keluar'],
                'tanggal_keluar' => $validated['tanggal_keluar'],
                'alasan_keluar' => $validated['alasan_keluar'],
                'sekolah_tujuan' => $validated['sekolah_tujuan'] ?? null,
                'nomor_surat_keluar' => $validated['nomor_surat'] ?? null,
                'file_surat_keluar' => $filePath ?: $siswa->file_surat_keluar,
                'kelas_terakhir' => $namaKelasTerakhir,
            ]);

            // Cabut sesi/token mobile siswa jika ada
            $user = \App\Models\User::where('id_siswa', $siswa->id_siswa)->first();
            if ($user) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', \App\Models\User::class)
                    ->where('tokenable_id', $user->id)
                    ->delete();
            }

            \App\Models\StudentMutation::create([
                'id_siswa' => $siswa->id_siswa,
                'tipe' => 'KELUAR',
                'kategori' => $validated['kategori_keluar'],
                'tanggal_mutasi' => $validated['tanggal_keluar'],
                'nama_kelas' => $namaKelasTerakhir,
                'alasan' => $validated['alasan_keluar'],
                'sekolah_asal_tujuan' => $validated['sekolah_tujuan'] ?? null,
                'nomor_surat' => $validated['nomor_surat'] ?? null,
                'file_surat' => $filePath ?: $siswa->file_surat_keluar,
                'dicatat_oleh' => auth()->id(),
            ]);
        });

        return redirect()->back()->with('success', "Status siswa {$siswa->nama_siswa} berhasil diproses keluar dan tercatat di rekap mutasi!");
    }

    /**
     * Pulihkan Siswa yang Sudah Keluar Kembali Menjadi AKTIF (Jika Salah Input)
     */
    public function restoreSiswa($id)
    {
        $siswa = \App\Models\Student::withoutGlobalScope('active')->findOrFail($id);

        DB::transaction(function () use ($siswa) {
            $siswa->update([
                'status_siswa' => 'AKTIF',
                'tanggal_keluar' => null,
                'alasan_keluar' => null,
                'sekolah_tujuan' => null,
                'nomor_surat_keluar' => null,
            ]);

            // Hapus catatan mutasi keluar terakhir agar rekap bulanan tetap akurat
            \App\Models\StudentMutation::where('id_siswa', $siswa->id_siswa)
                ->where('tipe', 'KELUAR')
                ->orderByDesc('id')
                ->limit(1)
                ->delete();
        });

        return redirect()->back()->with('success', "Siswa {$siswa->nama_siswa} berhasil diaktifkan kembali!");
    }

    private function uploadMutationLetter($file, string $prefix): ?string
    {
        if (!$file) {
            return null;
        }
        $dir = public_path('uploads/mutasi_siswa');
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '_', $prefix);
        $filename = 'surat_' . $safePrefix . '_' . time() . '_' . uniqid() . '.' . $ext;
        $file->move($dir, $filename);

        return '/uploads/mutasi_siswa/' . $filename;
    }

    /**
     * Hapus Data Siswa Secara Permanen
     */
    public function deleteSiswa($id)
    {
        $siswa = \App\Models\Student::withoutGlobalScope('active')->findOrFail($id);
        
        // Hapus akun user terkait jika ada
        \App\Models\User::where('id_siswa', $siswa->id_siswa)->delete();

        $siswa->delete();

        return redirect()->back()->with('success', 'Data siswa berhasil dihapus!');
    }

    /**
     * Tampilkan Daftar Guru (Nama & No WA)
     */
    public function guruIndex()
    {
        $teachers = \App\Models\Teacher::orderBy('nama_guru')->get();

        return Inertia::render('Admin/Guru', [
            'teachers' => $teachers
        ]);
    }

    /**
     * Export Data Siswa ke CSV
     */
    public function exportSiswa()
    {
        $headers = [
            'Content-type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename=data_siswa_lms.csv',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0'
        ];

        $columns = ['ID Internal (JANGAN DIUBAH)', 'NIS', 'NISN', 'Nama Siswa', 'Nama Kelas'];

        $callback = function() use ($columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            
            $students = \App\Models\Student::with('clas')->orderBy('id_kelas')->orderBy('nama_siswa')->get();
            foreach ($students as $siswa) {
                fputcsv($file, [
                    $siswa->id_siswa,
                    $siswa->nis,
                    $siswa->nisn,
                    $siswa->nama_siswa,
                    $siswa->clas ? $siswa->clas->nama_kelas : ''
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Preview Import Data Siswa dari CSV
     */
    public function importSiswa(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt'
        ]);

        $file = $request->file('file');
        $handle = fopen($file->getPathname(), "r");
        
        // Skip header
        fgetcsv($handle);
        
        $previewData = [];
        $existingNisn = \App\Models\Student::withoutGlobalScope('active')->pluck('id_siswa', 'nisn')->toArray();
        $existingNis = \App\Models\Student::withoutGlobalScope('active')->pluck('id_siswa', 'nis')->toArray();

        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $id_internal = trim($data[0] ?? '');
            $nis = trim($data[1] ?? '');
            $nisn = trim($data[2] ?? '');
            $nama = trim($data[3] ?? '');
            $nama_kelas = trim($data[4] ?? '');

            if (empty($nis) && empty($nama) && empty($nama_kelas)) {
                continue; // Skip empty rows
            }

            $status = 'VALID';
            $errorMsg = [];

            if (empty($nama_kelas)) {
                $status = 'ERROR';
                $errorMsg[] = 'Kelas kosong';
            } else {
                $kelas = \App\Models\Clas::where('nama_kelas', $nama_kelas)->first();
                if (!$kelas) {
                    $status = 'ERROR';
                    $errorMsg[] = "Kelas '$nama_kelas' belum terdaftar di sistem";
                }
            }

            if (empty($id_internal)) {
                // Anak Baru (Insert)
                if (empty($nisn)) {
                    $status = 'ERROR';
                    $errorMsg[] = 'NISN kosong untuk anak baru';
                } else if (isset($existingNisn[$nisn])) {
                    $status = 'ERROR';
                    $errorMsg[] = 'NISN sudah ada di database (duplikat)';
                }
                
                if (empty($nis)) {
                    $status = 'ERROR';
                    $errorMsg[] = 'NIS kosong untuk anak baru';
                } else if (isset($existingNis[$nis])) {
                    $status = 'ERROR';
                    $errorMsg[] = 'NIS sudah ada di database (duplikat)';
                }
            } else {
                // Anak Lama (Update), ID prioritas
                if (!\App\Models\Student::find($id_internal)) {
                    $status = 'ERROR';
                    $errorMsg[] = 'ID Internal tidak ditemukan di sistem';
                }
            }

            $previewData[] = [
                'id_internal' => $id_internal,
                'nis' => $nis,
                'nisn' => $nisn,
                'nama' => $nama,
                'kelas' => $nama_kelas,
                'status' => $status,
                'error_msg' => implode(', ', $errorMsg)
            ];
        }
        fclose($handle);

        return response()->json([
            'success' => true,
            'preview_data' => $previewData
        ]);
    }

    /**
     * Konfirmasi dan Simpan Import Data Siswa
     */
    public function importConfirmSiswa(Request $request)
    {
        $request->validate([
            'students' => 'required|array'
        ]);

        $successCount = 0;
        $errorCount = 0;

        DB::beginTransaction();
        try {
            foreach ($request->students as $row) {
                if ($row['status'] === 'ERROR') {
                    $errorCount++;
                    continue; // Skip the ones still erroring
                }

                $kelas = \App\Models\Clas::where('nama_kelas', $row['kelas'])->first();
                if (!$kelas) {
                    $errorCount++;
                    continue;
                }

                if (!empty($row['id_internal'])) {
                    // Update Siswa Lama
                    \App\Models\Student::where('id_siswa', $row['id_internal'])->update([
                        'nis' => $row['nis'],
                        'nisn' => $row['nisn'],
                        'nama_siswa' => $row['nama'],
                        'id_kelas' => $kelas->id_kelas
                    ]);
                    $successCount++;
                } else {
                    // Insert Siswa Baru
                    $newSiswa = \App\Models\Student::create([
                        'nis' => $row['nis'],
                        'nisn' => $row['nisn'],
                        'nama_siswa' => $row['nama'],
                        'id_kelas' => $kelas->id_kelas,
                        'status_siswa' => 'AKTIF',
                        'tanggal_masuk' => now()->toDateString(),
                        'jenis_masuk' => 'SISWA_BARU',
                    ]);

                    \App\Models\StudentMutation::create([
                        'id_siswa' => $newSiswa->id_siswa,
                        'tipe' => 'MASUK',
                        'kategori' => 'SISWA_BARU',
                        'tanggal_mutasi' => now()->toDateString(),
                        'nama_kelas' => $kelas->nama_kelas,
                        'alasan' => 'Import Data Siswa Baru',
                        'dicatat_oleh' => auth()->id(),
                    ]);
                    $successCount++;
                }
            }
            
            DB::commit();
            return redirect()->back()->with('success', "$successCount siswa berhasil disimpan, $errorCount gagal/dilewati.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menyimpan data: ' . $e->getMessage());
        }
    }

    /**
     * Tampilkan Manajemen Event & Libur
     */
    public function eventIndex()
    {
        $events = \App\Models\Event::orderBy('tanggal', 'desc')->get();
        $classes = \App\Models\Clas::orderBy('tingkat')->orderBy('nama_kelas')->get();

        return Inertia::render('Admin/ManajemenEvent', [
            'events' => $events,
            'classes' => $classes,
        ]);
    }

    /**
     * Simpan Event Baru
     */
    public function storeEvent(Request $request)
    {
        $request->validate([
            'nama_event' => 'required|string|max:255',
            'tanggal' => 'required|date',
            'target_shift' => 'nullable|in:PAGI,SIANG,SEMUA',
            'jam_ke' => 'nullable|array',
            'jam_ke.*' => 'integer',
            'target_kelas' => 'nullable|array',
            'target_kelas.*' => 'exists:classes,id_kelas',
        ]);

        \App\Models\Event::create([
            'nama_event' => $request->nama_event,
            'tanggal' => $request->tanggal,
            'target_shift' => $request->target_shift === 'SEMUA' ? null : $request->target_shift,
            'jam_ke' => empty($request->jam_ke) ? null : $request->jam_ke,
            'target_kelas' => empty($request->target_kelas) ? null : $request->target_kelas,
        ]);

        return redirect()->back()->with('success', 'Event berhasil ditambahkan!');
    }

    /**
     * Hapus Event
     */
    public function deleteEvent($id)
    {
        $event = \App\Models\Event::findOrFail($id);
        $event->delete();

        return redirect()->back()->with('success', 'Event berhasil dihapus!');
    }
    /**
     * Tampilkan Monitoring Nilai (Untuk Kurikulum)
     */
    public function monitoringNilai()
    {
        // Tarik semua kelas beserta wali kelasnya dan siswanya
        $defaultKkm = \App\Models\AppSetting::current()->default_kkm ?? 75;
        $classes = \App\Models\Clas::with(['waliKelas'])->orderBy('tingkat')->orderBy('nama_kelas')->get();
        
        $classesData = [];

        foreach ($classes as $kelas) {
            $students = \App\Models\Student::where('id_kelas', $kelas->id_kelas)->get();
            $studentsData = [];

            foreach ($students as $siswa) {
                // Cek Nilai Akhir (ReportCard)
                $reportCards = \App\Models\ReportCard::where('id_siswa', $siswa->id_siswa)->get();
                $avgScore = 0;
                $hasReportCard = false;

                if ($reportCards->count() > 0) {
                    $avgScore = round($reportCards->avg('nilai_akhir'), 1);
                    $hasReportCard = true;
                } else {
                    // Fallback: Cek nilai formatif/sumatif berjalan
                    $newGrades = \App\Models\StudentAssessmentScore::where('id_siswa', $siswa->id_siswa)->get();
                    if ($newGrades->count() > 0) {
                        $avgScore = round($newGrades->avg('nilai'), 1);
                    } else {
                        $studentGrades = \App\Models\StudentGrade::where('id_siswa', $siswa->id_siswa)->get();
                        if ($studentGrades->count() > 0) {
                            $avgScore = round($studentGrades->avg('nilai'), 1);
                        }
                    }
                }

                $status = ($avgScore > 0 && $avgScore < $defaultKkm) ? 'KURANG' : 'AMAN';

                $studentsData[] = [
                    'id_siswa' => $siswa->id_siswa,
                    'nis' => $siswa->nis,
                    'nama_siswa' => $siswa->nama_siswa,
                    'avg_score' => $avgScore,
                    'has_report_card' => $hasReportCard,
                    'status' => $status
                ];
            }

            // Hitung statistik kelas ini
            $totalSiswa = count($studentsData);
            $totalKurang = count(array_filter($studentsData, function($s) { return $s['status'] === 'KURANG'; }));

            // Nomor WA Wali Kelas (jika ada) untuk WhatsApp
            $waliHp = $kelas->waliKelas ? ($kelas->waliKelas->no_wa ?? $kelas->waliKelas->no_hp ?? null) : null;
            // Jika wali hp null, beri default atau null
            // Pastikan format hp diawali dengan 62
            if ($waliHp && strpos($waliHp, '0') === 0) {
                $waliHp = '62' . substr($waliHp, 1);
            }

            $classesData[] = [
                'id_kelas' => $kelas->id_kelas,
                'nama_kelas' => $kelas->nama_kelas,
                'nama_wali' => $kelas->waliKelas ? $kelas->waliKelas->nama_guru : 'Belum Atur Wali',
                'no_hp_wali' => $waliHp,
                'total_siswa' => $totalSiswa,
                'total_kurang' => $totalKurang,
                'students' => $studentsData
            ];
        }

        return Inertia::render('Admin/MonitoringNilai', [
            'classesData' => $classesData,
            'defaultKkm' => $defaultKkm,
        ]);
    }

    /**
     * Tampilkan Kalender Pendidikan (Timeline)
     */
    public function timeline()
    {
        $calendars = \App\Models\AcademicCalendar::orderBy('start_date', 'asc')->get();

        return Inertia::render('Admin/Timeline', [
            'calendars' => $calendars
        ]);
    }

    /**
     * Simpan Event Kalender Akademik Baru
     */
    public function storeTimeline(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'type' => 'required|in:LIBUR,UJIAN,KEGIATAN,LAINNYA',
            'color' => 'required|string|max:20',
        ]);

        \App\Models\AcademicCalendar::create($request->all());

        return redirect()->back()->with('success', 'Kalender akademik berhasil ditambahkan!');
    }

    /**
     * Hapus Event Kalender Akademik
     */
    public function deleteTimeline($id)
    {
        \App\Models\AcademicCalendar::findOrFail($id)->delete();

        return redirect()->back()->with('success', 'Kalender akademik berhasil dihapus!');
    }

    /**
     * Laporan Performa Guru dan Wali Kelas
     */
    public function laporanPerforma(Request $request)
    {
        $operationMode = \App\Models\AppSetting::current()->operation_mode ?? 'PRO';
        $semester = $request->input('semester', 'GANJIL'); // GANJIL = Jul-Des, GENAP = Jan-Jun
        $year = (int) $request->input('year', date('Y'));
        $month = $request->input('month', 'ALL'); // ALL atau 1..12

        // Tentukan rentang tanggal berdasarkan bulan spesifik atau 1 semester
        if ($month !== 'ALL' && is_numeric($month) && (int) $month >= 1 && (int) $month <= 12) {
            $m = (int) $month;
            $startDate = \Carbon\Carbon::createFromDate($year, $m, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, $m, 1)->endOfMonth()->toDateString();
            $defaultWeeks = 4;
        } elseif ($semester === 'GANJIL') {
            $startDate = \Carbon\Carbon::createFromDate($year, 7, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, 12, 31)->endOfMonth()->toDateString();
            $defaultWeeks = 18;
        } else {
            $startDate = \Carbon\Carbon::createFromDate($year, 1, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, 6, 30)->endOfMonth()->toDateString();
            $defaultWeeks = 18;
        }

        // Hitung minggu efektif otomatis dari Kalender & Event Libur (bisa di-override manual oleh Admin via request)
        $autoWeeks = app(\App\Services\EffectiveWeekService::class)->calculateEffectiveWeeks($startDate, $endDate, null, $semester);
        $mingguEfektif = max(1, (int) $request->input('minggu_efektif', $autoWeeks));

        // Ambil semua sesi KBM dalam rentang tanggal
        $kbmPeriode = \App\Models\KbmSession::with('guruAktual')
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->get();

        // Ambil daftar kelas untuk mengetahui siapa wali kelasnya
        $classes = \App\Models\Clas::with('waliKelas')->get();

        // Alokasi Mapel Kelas per Guru Utama (untuk Target Pertemuan & Target JP)
        $allocationsByGuru = \App\Models\ClassSubject::with(['clas:id_kelas,nama_kelas', 'subject:id_mapel,nama_mapel'])
            ->whereNotNull('id_guru_mutlak')
            ->get()
            ->groupBy('id_guru_mutlak');

        $grouped = $kbmPeriode->groupBy('id_guru_aktual');
        $allTeachers = \App\Models\Teacher::orderBy('nama_guru')->get();

        $laporanGuru = $allTeachers->map(function ($guru) use ($grouped, $allocationsByGuru, $mingguEfektif) {
            $allSessions = $grouped->get($guru->id_guru, collect());
            $proSessions = $allSessions->where('status_guru', '!=', 'PENDING');

            // Mode Pro metrics
            $total = $proSessions->count();
            $hadir = $proSessions->where('status_guru', 'HADIR')->count();
            $terlambat = $proSessions->where('status_guru', 'TERLAMBAT')->count();
            $alpa = $proSessions->where('status_guru', 'ALPA')->count();
            $pctHadir = $total > 0 ? round(($hadir / $total) * 100, 1) : 0;

            // Mode Sederhana metrics: dihitung sejak kelas dibuka (AKTIF) atau SELESAI
            $realisasiSessions = $allSessions->whereIn('status_sesi', ['AKTIF', 'SELESAI']);
            $allocs = $allocationsByGuru->get($guru->id_guru, collect());

            $targetPertemuanMingguan = $allocs->count();
            $targetJpMingguan = (int) $allocs->sum('durasi_jp');
            $targetPertemuanPeriode = $targetPertemuanMingguan * $mingguEfektif;
            $targetJpPeriode = $targetJpMingguan * $mingguEfektif;

            $realisasiPertemuan = $realisasiSessions->count();
            $pertemuanUtama = $realisasiSessions->filter(fn ($s) => (int) $s->id_guru_terjadwal === (int) $guru->id_guru)->count();
            $pertemuanInval = $realisasiSessions->filter(fn ($s) => (int) $s->id_guru_terjadwal !== (int) $guru->id_guru)->count();

            $realisasiJp = (int) $realisasiSessions->sum(fn ($s) => $s->jumlah_jp ?? 1);
            $jpUtama = (int) $realisasiSessions->filter(fn ($s) => (int) $s->id_guru_terjadwal === (int) $guru->id_guru)->sum(fn ($s) => $s->jumlah_jp ?? 1);
            $jpInval = (int) $realisasiSessions->filter(fn ($s) => (int) $s->id_guru_terjadwal !== (int) $guru->id_guru)->sum(fn ($s) => $s->jumlah_jp ?? 1);

            $capaianJpPct = $targetJpPeriode > 0
                ? round(($realisasiJp / $targetJpPeriode) * 100, 1)
                : ($realisasiJp > 0 ? 100.0 : 0.0);

            $kelasMapelSummary = $allocs->map(function ($a) {
                return ($a->clas->nama_kelas ?? '-') . ' (' . ($a->subject->nama_mapel ?? '-') . ' ' . ($a->durasi_jp ?? 1) . 'JP)';
            })->implode('; ');

            return [
                'id_guru' => $guru->id_guru,
                'kode_guru' => $guru->kode_guru,
                'nama_guru' => $guru->nama_guru,
                'kelas_mapel' => $kelasMapelSummary ?: '-',
                // Pro fields
                'total_sesi' => $total,
                'hadir' => $hadir,
                'terlambat' => $terlambat,
                'alpa' => $alpa,
                'persentase' => $pctHadir,
                // Simple / Honor Target vs Realisasi fields
                'target_pertemuan_mingguan' => $targetPertemuanMingguan,
                'target_jp_mingguan' => $targetJpMingguan,
                'target_pertemuan_periode' => $targetPertemuanPeriode,
                'target_jp_periode' => $targetJpPeriode,
                'realisasi_pertemuan' => $realisasiPertemuan,
                'pertemuan_utama' => $pertemuanUtama,
                'pertemuan_inval' => $pertemuanInval,
                'realisasi_jp' => $realisasiJp,
                'jp_utama' => $jpUtama,
                'jp_inval' => $jpInval,
                'selisih_jp' => $realisasiJp - $targetJpPeriode,
                'capaian_jp_pct' => $capaianJpPct,
            ];
        })->values();

        // -------------------------------------------------------------
        // PERFORMA WALI KELAS (Dari Penilaian Kuesioner)
        // -------------------------------------------------------------
        $kuesionerWaliKelasIds = \App\Models\Questionnaire::where('tipe', 'WALI_KELAS')->pluck('id_questionnaire');
        
        $responsesWaliKelas = \App\Models\QuestionnaireResponse::whereIn('id_questionnaire', $kuesionerWaliKelasIds)
            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->get();

        $rekapWaliKelas = $responsesWaliKelas->groupBy('id_guru_target')->map(function ($responses) {
            return [
                'avg_rating' => round($responses->avg('rating_score'), 2),
                'total_respon' => $responses->unique('id_siswa')->count()
            ];
        });

        $laporanWaliKelas = $classes->filter(function($cls) { return $cls->id_guru_wali; })->map(function ($cls) use ($rekapWaliKelas) {
            $stats = $rekapWaliKelas->get($cls->id_guru_wali, ['avg_rating' => 0, 'total_respon' => 0]);
            return [
                'id_guru' => $cls->id_guru_wali,
                'nama_guru' => $cls->waliKelas ? $cls->waliKelas->nama_guru : 'Tidak Diketahui',
                'kelas_wali' => $cls->nama_kelas,
                'skor_kuesioner' => $stats['avg_rating'], // Skala 1-5
                'persentase' => $stats['avg_rating'] > 0 ? round(($stats['avg_rating'] / 5) * 100, 1) : 0, 
                'total_respon' => $stats['total_respon']
            ];
        })->values();

        // -------------------------------------------------------------
        // KEAKTIVAN SISWA (Berdasarkan akumulasi Sakit, Izin, Alpa terbanyak)
        // -------------------------------------------------------------
        $studentAttendances = \App\Models\StudentAttendance::with(['student.clas'])
            ->whereHas('kbmSession', function($q) use ($startDate, $endDate) {
                $q->whereBetween('tanggal', [$startDate, $endDate]);
            })
            ->whereIn('status', ['SAKIT', 'IZIN', 'ALPA'])
            ->get();

        $laporanSiswa = $studentAttendances->groupBy('id_siswa')->map(function ($attendances) {
            $first = $attendances->first()->student;
            $sakit = $attendances->where('status', 'SAKIT')->count();
            $izin = $attendances->where('status', 'IZIN')->count();
            $alpa = $attendances->where('status', 'ALPA')->count();
            $totalTidakHadir = $sakit + $izin + $alpa;

            return [
                'id_siswa' => $attendances->first()->id_siswa,
                'nama_siswa' => $first->nama_siswa ?? 'Siswa Tidak Ditemukan',
                'nis' => $first->nis ?? '-',
                'kelas' => $first->clas->nama_kelas ?? 'Unknown',
                'sakit' => $sakit,
                'izin' => $izin,
                'alpa' => $alpa,
                'total_tidak_hadir' => $totalTidakHadir,
            ];
        })
        ->sortByDesc('total_tidak_hadir')
        ->values()
        ->take(50);

        $setting = \App\Models\AppSetting::current();
        $academicYear = $request->input(
            'academic_year',
            $setting->academic_year ?? ($semester === 'GANJIL' ? "{$year}/" . ($year + 1) : ($year - 1) . "/{$year}")
        );
        $tpProgressReport = app(\App\Services\CpTpLearningService::class)->getTeacherAchievementReport($academicYear, $semester);

        return Inertia::render('Admin/LaporanPerforma', [
            'laporanGuru' => $laporanGuru,
            'laporanWaliKelas' => $laporanWaliKelas,
            'laporanSiswa' => $laporanSiswa,
            'tpProgressReport' => $tpProgressReport,
            'academicYear' => $academicYear,
            'selectedSemester' => $semester,
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'mingguEfektif' => $mingguEfektif,
            'operationMode' => $operationMode,
        ]);
    }

    /**
     * Jurnal Tatap Muka Harian & Riwayat Timeline KBM
     */
    public function jurnalIndex(Request $request)
    {
        $semester = $request->input('semester', 'GANJIL'); // GANJIL = Jul-Des, GENAP = Jan-Jun
        $year = $request->input('year', date('Y'));
        $id_kelas = $request->input('id_kelas');
        $id_guru = $request->input('id_guru');
        $id_mapel = $request->input('id_mapel');

        // Tentukan rentang tanggal berdasarkan semester
        if ($semester === 'GANJIL') {
            $startDate = \Carbon\Carbon::createFromDate($year, 7, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, 12, 31)->endOfMonth()->toDateString();
        } else {
            $startDate = \Carbon\Carbon::createFromDate($year, 1, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, 6, 30)->endOfMonth()->toDateString();
        }

        // Ambil semua guru untuk filter dan statistik
        $teachers = \App\Models\Teacher::orderBy('nama_guru')->get();
        $classes = \App\Models\Clas::orderBy('nama_kelas')->get();
        $subjects = \App\Models\Subject::orderBy('nama_mapel')->get();

        // Query semua sesi KBM dalam rentang semester/tahun ini untuk hitung statistik kehadiran guru
        $sessionsAll = \App\Models\KbmSession::whereBetween('tanggal', [$startDate, $endDate])->get();

        $teacherStats = $teachers->map(function ($teacher) use ($sessionsAll) {
            $sessions = $sessionsAll->filter(function($s) use ($teacher) {
                return $s->id_guru_terjadwal == $teacher->id_guru || $s->id_guru_aktual == $teacher->id_guru;
            });
            $total = $sessions->count();
            $hadir = $sessions->whereIn('status_guru', ['HADIR', 'TERLAMBAT'])->count();
            $alpa = $sessions->where('status_guru', 'ALPA')->count();
            $pending = $sessions->where('status_guru', 'PENDING')->count();

            return [
                'id_guru' => $teacher->id_guru,
                'nama_guru' => $teacher->nama_guru,
                'total_sesi' => $total,
                'hadir' => $hadir,
                'alpa' => $alpa,
                'pending' => $pending,
                'persentase_kehadiran' => $total > 0 ? round(($hadir / $total) * 100, 1) : 100,
            ];
        });

        // Query timeline KBM
        $query = \App\Models\KbmSession::with(['clas', 'subject', 'guruAktual', 'guruTerjadwal', 'attendances.student'])
            ->whereBetween('tanggal', [$startDate, $endDate]);

        if ($id_kelas) {
            $query->where('id_kelas', $id_kelas);
        }

        if ($id_guru) {
            $query->where(function($q) use ($id_guru) {
                $q->where('id_guru_terjadwal', $id_guru)
                  ->orWhere('id_guru_aktual', $id_guru);
            });
        }

        if ($id_mapel) {
            $query->where('id_mapel', $id_mapel);
        }

        $sessions = $query->orderBy('tanggal', 'desc')
            ->orderBy('jam_ke', 'desc')
            ->get()
            ->map(function($session) {
                $totalSiswa = \App\Models\Student::where('id_kelas', $session->id_kelas)->count();
                $hadir = $session->attendances->where('status', 'HADIR')->count();
                $sakit = $session->attendances->where('status', 'SAKIT')->count();
                $izin = $session->attendances->where('status', 'IZIN')->count();
                $alpa = $session->attendances->where('status', 'ALPA')->count();

                $details = $session->attendances->map(function($att) {
                    return [
                        'nama' => $att->student->nama_siswa ?? 'Unknown',
                        'nis' => $att->student->nis ?? '-',
                        'status' => $att->status,
                        'waktu' => $att->waktu_presensi ? $att->waktu_presensi->format('H:i') : '-',
                        'metode' => $att->metode,
                    ];
                })->sortBy('nama')->values();

                return [
                    'id' => $session->id,
                    'tanggal' => $session->tanggal->format('Y-m-d'),
                    'kelas' => $session->clas->nama_kelas ?? 'Unknown',
                    'mapel' => $session->subject->nama_mapel ?? 'Unknown',
                    'guru' => $session->guruAktual->nama_guru ?? $session->guruTerjadwal->nama_guru ?? 'Unknown',
                    'jam_ke' => $session->jam_ke,
                    'status_sesi' => $session->status_sesi,
                    'status_guru' => $session->status_guru,
                    'materi_log' => $session->materi_log ?? '-',
                    'scan_masuk' => $session->waktu_scan_masuk ? $session->waktu_scan_masuk->format('H:i') : '-',
                    'stats' => [
                        'total' => $totalSiswa,
                        'hadir' => $hadir,
                        'sakit' => $sakit,
                        'izin' => $izin,
                        'alpa' => $alpa,
                    ],
                    'details' => $details,
                ];
            });

        return Inertia::render('Admin/Jurnal/Index', [
            'sessions' => $sessions,
            'classes' => $classes,
            'teachers' => $teachers,
            'subjects' => $subjects,
            'teacherStats' => $teacherStats,
            'filters' => [
                'year' => (int)$year,
                'semester' => $semester,
                'id_kelas' => $id_kelas ? (int)$id_kelas : null,
                'id_guru' => $id_guru ? (int)$id_guru : null,
                'id_mapel' => $id_mapel ? (int)$id_mapel : null,
            ]
        ]);
    }

    /**
     * Tampilkan Laporan Kasus & Pembinaan Siswa Terpusat
     */
    public function laporanKasusSiswa(Request $request)
    {
        $id_kelas = $request->input('id_kelas');
        $kategori_kasus = $request->input('kategori_kasus');
        $tipe_tindakan = $request->input('tipe_tindakan');

        $query = \App\Models\StudentDiscipline::with(['student.clas.waliKelas'])
            ->orderBy('tanggal_tindakan', 'desc')
            ->orderBy('created_at', 'desc');

        if ($id_kelas) {
            $query->whereHas('student', function ($q) use ($id_kelas) {
                $q->where('id_kelas', $id_kelas);
            });
        }

        if ($kategori_kasus) {
            $query->where('kategori_kasus', $kategori_kasus);
        }

        if ($tipe_tindakan) {
            $query->where('tipe_tindakan', $tipe_tindakan);
        }

        $cases = $query->get()->map(function($item) {
            return [
                'id' => $item->id,
                'nama_siswa' => $item->student->nama_siswa ?? 'Siswa Tidak Ditemukan',
                'nis' => $item->student->nis ?? '-',
                'nama_kelas' => $item->student->clas->nama_kelas ?? 'Tidak Diketahui',
                'nama_wali' => $item->student->clas->waliKelas->nama_guru ?? 'Belum Diatur',
                'kategori_kasus' => $item->kategori_kasus,
                'kasus_detail' => $item->kasus_detail ?? '-',
                'tipe_tindakan' => $item->tipe_tindakan,
                'tanggal_tindakan' => $item->tanggal_tindakan,
                'keterangan' => $item->keterangan ?? '-',
                'tindakan_lanjut' => $item->tindakan_lanjut ?? '-',
                'foto_bukti' => $item->foto_bukti,
            ];
        });

        $classes = \App\Models\Clas::orderBy('nama_kelas')->get();

        return Inertia::render('Admin/LaporanKasusSiswa', [
            'cases' => $cases,
            'classes' => $classes,
            'filters' => [
                'id_kelas' => $id_kelas ? (int)$id_kelas : null,
                'kategori_kasus' => $kategori_kasus,
                'tipe_tindakan' => $tipe_tindakan,
            ]
        ]);
    }

    /**
     * Manajemen Penugasan Guru Piket
     */
    public function piketIndex()
    {
        $teachers = \App\Models\Teacher::orderBy('nama_guru')->get(['id_guru', 'nama_guru']);
        $allTeachers = \App\Models\Teacher::get(['id_guru', 'piket_pagi', 'piket_siang']);
        
        $assignments = [
            'PAGI' => ['SENIN' => null, 'SELASA' => null, 'RABU' => null, 'KAMIS' => null, 'JUMAT' => null, 'SABTU' => null],
            'SIANG' => ['SENIN' => null, 'SELASA' => null, 'RABU' => null, 'KAMIS' => null, 'JUMAT' => null, 'SABTU' => null],
        ];

        foreach ($allTeachers as $t) {
            $pagi = is_array($t->piket_pagi) ? $t->piket_pagi : [];
            $siang = is_array($t->piket_siang) ? $t->piket_siang : [];
            foreach ($pagi as $hari) {
                if (array_key_exists($hari, $assignments['PAGI'])) {
                    $assignments['PAGI'][$hari] = $t->id_guru;
                }
            }
            foreach ($siang as $hari) {
                if (array_key_exists($hari, $assignments['SIANG'])) {
                    $assignments['SIANG'][$hari] = $t->id_guru;
                }
            }
        }

        return Inertia::render('Admin/ManajemenPiket', [
            'teachers' => $teachers,
            'initialAssignments' => $assignments,
        ]);
    }

    public function updatePiket(Request $request)
    {
        $request->validate([
            'assignments' => 'required|array',
            'assignments.PAGI' => 'required|array',
            'assignments.SIANG' => 'required|array',
        ]);

        $assignments = $request->assignments;
        
        // Rebuild mapping: id_guru => ['piket_pagi' => [], 'piket_siang' => []]
        $teacherMap = [];
        foreach (['PAGI', 'SIANG'] as $shift) {
            foreach ($assignments[$shift] as $hari => $id_guru) {
                if ($id_guru) {
                    if (!isset($teacherMap[$id_guru])) {
                        $teacherMap[$id_guru] = ['piket_pagi' => [], 'piket_siang' => []];
                    }
                    if ($shift === 'PAGI') {
                        $teacherMap[$id_guru]['piket_pagi'][] = $hari;
                    } else {
                        $teacherMap[$id_guru]['piket_siang'][] = $hari;
                    }
                }
            }
        }

        $allTeachers = \App\Models\Teacher::all();
        foreach ($allTeachers as $t) {
            $needsSave = false;
            if (isset($teacherMap[$t->id_guru])) {
                $t->piket_pagi = $teacherMap[$t->id_guru]['piket_pagi'];
                $t->piket_siang = $teacherMap[$t->id_guru]['piket_siang'];
                $needsSave = true;
            } else {
                if (!empty($t->piket_pagi) || !empty($t->piket_siang)) {
                    $t->piket_pagi = [];
                    $t->piket_siang = [];
                    $needsSave = true;
                }
            }
            if ($needsSave) {
                $t->save();
            }
        }

        return redirect()->back()->with('success', 'Jadwal piket berhasil diperbarui!');
    }

    public function kehadiranGuruIndex(Request $request)
    {
        $tanggal = $request->input('tanggal', now()->toDateString());
        $parsed = \Carbon\Carbon::parse($tanggal);
        $bulan = (int) $request->input('bulan', $parsed->month);
        $tahun = (int) $request->input('tahun', $parsed->year);

        $startMonth = \Carbon\Carbon::create($tahun, $bulan, 1)->startOfMonth()->toDateString();
        $endMonth = \Carbon\Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();
        $operationMode = \App\Models\AppSetting::current()->operation_mode ?? 'PRO';

        $teachers = \App\Models\Teacher::where('is_active', true)
            ->orderBy('nama_guru')
            ->get(['id_guru', 'kode_guru', 'nama_guru', 'shift_pagi', 'shift_siang', 'no_wa']);

        // 1. Kehadiran Harian pada tanggal terpilih
        $dailyTodayMap = \App\Models\TeacherAttendance::where('tanggal', $tanggal)
            ->get()
            ->keyBy('id_guru');

        $todaySessionsByGuru = \App\Models\KbmSession::where('tanggal', $tanggal)
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->selectRaw('id_guru_aktual, COUNT(*) as sesi_cnt, COALESCE(SUM(jumlah_jp), COUNT(*)) as jp_cnt')
            ->groupBy('id_guru_aktual')
            ->get()
            ->keyBy('id_guru_aktual');

        $dailyRows = $teachers->map(function ($t) use ($dailyTodayMap, $todaySessionsByGuru) {
            $att = $dailyTodayMap->get($t->id_guru);
            $sesiToday = $todaySessionsByGuru->get($t->id_guru);
            $sesiCnt = (int) ($sesiToday->sesi_cnt ?? 0);
            $jpCnt = (int) ($sesiToday->jp_cnt ?? 0);

            return [
                'id_guru' => $t->id_guru,
                'kode_guru' => $t->kode_guru,
                'nama_guru' => $t->nama_guru,
                'shift' => $att?->shift ?? ($t->shift_pagi ? 'PAGI' : 'SIANG'),
                'status' => $att?->status ?? ($sesiCnt > 0 ? 'HADIR' : null),
                'is_auto_from_session' => !$att && $sesiCnt > 0,
                'waktu_datang' => $att?->waktu_datang,
                'keterangan_jam' => $att?->keterangan_jam ?? '',
                'sesi_hari_ini' => $sesiCnt,
                'jp_hari_ini' => $jpCnt,
            ];
        })->values();

        // 2. Rekap Akumulasi Bulanan Kehadiran Harian Guru
        $monthlyDailyAll = \App\Models\TeacherAttendance::whereBetween('tanggal', [$startMonth, $endMonth])
            ->get()
            ->groupBy('id_guru');

        // Hari-hari di mana guru membuka sesi kelas (otomatis terhitung hadir di hari tersebut walau piket lupa centang)
        $monthlyTeachingDays = \App\Models\KbmSession::whereBetween('tanggal', [$startMonth, $endMonth])
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->get(['id_guru_aktual', 'tanggal'])
            ->groupBy('id_guru_aktual');

        $monthlyDailySummary = $teachers->map(function ($t) use ($monthlyDailyAll, $monthlyTeachingDays) {
            $rows = $monthlyDailyAll->get($t->id_guru, collect());
            $recordedDates = $rows->map(fn ($r) => substr((string) $r->tanggal, 0, 10))->flip();

            $extraSessionDays = collect($monthlyTeachingDays->get($t->id_guru, collect()))
                ->map(fn ($s) => $s->tanggal instanceof \Carbon\Carbon ? $s->tanggal->toDateString() : substr((string) $s->tanggal, 0, 10))
                ->unique()
                ->reject(fn ($d) => $recordedDates->has($d))
                ->count();

            $hadir = $rows->where('status', 'HADIR')->count() + $extraSessionDays;
            $terlambat = $rows->where('status', 'TERLAMBAT')->count();
            $sakit = $rows->where('status', 'SAKIT')->count();
            $izin = $rows->where('status', 'IZIN')->count();
            $alpa = $rows->where('status', 'ALPA')->count();
            $lainnya = $rows->where('status', 'LAINNYA')->count();

            return [
                'id_guru' => $t->id_guru,
                'kode_guru' => $t->kode_guru,
                'nama_guru' => $t->nama_guru,
                'hadir' => $hadir + $terlambat,
                'terlambat' => $terlambat,
                'sakit' => $sakit,
                'izin' => $izin,
                'alpa_harian' => $alpa,
                'lainnya' => $lainnya,
            ];
        })->values();

        // 3. Rekap Kehadiran Per Sesi Pembelajaran (Mode Sederhana: TANPA Alfa Sesi; Mode Pro: Dengan Kepatuhan Slot)
        $sessionsMonth = \App\Models\KbmSession::whereBetween('tanggal', [$startMonth, $endMonth])->get();

        $sessionSummary = $teachers->map(function ($t) use ($sessionsMonth, $operationMode) {
            $realized = $sessionsMonth->filter(fn ($s) =>
                (int) $s->id_guru_aktual === (int) $t->id_guru && in_array($s->status_sesi, ['AKTIF', 'SELESAI'], true)
            );
            $sesiTerlaksana = $realized->count();
            $jpTerlaksana = (int) $realized->sum(fn ($s) => $s->jumlah_jp ?: 1);

            if ($operationMode === 'SIMPLE') {
                // Mode Sederhana: Guru TIDAK PERNAH dihitung Alfa per sesi pembelajaran
                return [
                    'id_guru' => $t->id_guru,
                    'kode_guru' => $t->kode_guru,
                    'nama_guru' => $t->nama_guru,
                    'sesi_terlaksana' => $sesiTerlaksana,
                    'jp_terlaksana' => $jpTerlaksana,
                    'sesi_terjadwal' => null,
                    'alpa_sesi' => 0,
                    'pct_sesi' => null,
                ];
            }

            // Mode Pro: Hitung slot terjadwal & sesi Alfa
            $scheduled = $sessionsMonth->where('id_guru_terjadwal', $t->id_guru);
            $totalScheduled = $scheduled->count();
            $alpaSesi = $scheduled->where('status_guru', 'ALPA')->count();
            $pct = $totalScheduled > 0 ? round((($totalScheduled - $alpaSesi) / $totalScheduled) * 100) : 100;

            return [
                'id_guru' => $t->id_guru,
                'kode_guru' => $t->kode_guru,
                'nama_guru' => $t->nama_guru,
                'sesi_terlaksana' => $sesiTerlaksana,
                'jp_terlaksana' => $jpTerlaksana,
                'sesi_terjadwal' => $totalScheduled,
                'alpa_sesi' => $alpaSesi,
                'pct_sesi' => $pct,
            ];
        })->values();

        return Inertia::render('Admin/KehadiranGuru', [
            'operationMode' => $operationMode,
            'tanggal' => $tanggal,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'dailyRows' => $dailyRows,
            'monthlyDailySummary' => $monthlyDailySummary,
            'sessionSummary' => $sessionSummary,
        ]);
    }

    public function simpanKehadiranHarianGuru(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => 'required|date',
            'id_guru' => 'required|exists:teachers,id_guru',
            'status' => 'required|in:HADIR,TERLAMBAT,SAKIT,IZIN,ALPA,LAINNYA',
            'shift' => 'nullable|in:PAGI,SIANG',
            'keterangan_jam' => 'nullable|string|max:255',
        ]);

        $teacher = \App\Models\Teacher::findOrFail($validated['id_guru']);
        $shift = $validated['shift'] ?? ($teacher->shift_pagi ? 'PAGI' : 'SIANG');

        \App\Models\TeacherAttendance::updateOrCreate(
            [
                'tanggal' => $validated['tanggal'],
                'id_guru' => $teacher->id_guru,
            ],
            [
                'shift' => $shift,
                'status' => $validated['status'],
                'waktu_datang' => in_array($validated['status'], ['HADIR', 'TERLAMBAT'], true) ? now()->toTimeString() : null,
                'keterangan_jam' => $validated['keterangan_jam'] ?? null,
            ]
        );

        return redirect()->back()->with('success', "Kehadiran harian {$teacher->nama_guru} berhasil disimpan.");
    }

    public function kepatuhanGuru()
    {
        // 1. Belum memiliki Pemetaan Pembelajaran (TP Global) pada mapel yang diajar
        $noTpMapping = \App\Models\ClassSubject::with(['clas', 'subject', 'guruMutlak'])
            ->whereNotNull('id_guru_mutlak')
            ->get()
            ->filter(function ($cs) {
                $hasTp = \App\Models\LearningObjective::where(function ($q) use ($cs) {
                    $q->where('id_mapel', $cs->id_mapel)
                        ->orWhereHas('cp', fn ($cq) => $cq->where('id_mapel', $cs->id_mapel));
                })->exists();
                return !$hasTp;
            })
            ->map(function ($cs) {
                return [
                    'nama_guru' => $cs->guruMutlak->nama_guru ?? 'Unknown',
                    'nama_kelas' => $cs->clas->nama_kelas ?? '—',
                    'nama_mapel' => $cs->subject->nama_mapel ?? '—',
                    'no_wa' => $cs->guruMutlak->no_wa ?? null,
                ];
            })->values()->toArray();

        // 2. Belum melakukan asesmen (nilai kosong)
        $emptyGrades = \App\Models\LearningObjective::with(['teacher', 'subject', 'classes', 'cp.subject'])
            ->get()
            ->filter(function ($tp) {
                $hasTaskGrade = \App\Models\AssignmentSubmission::where('status', 'DINILAI')
                    ->whereNotNull('nilai')
                    ->whereHas('assignment', fn ($aq) => $aq->where('id_tp', $tp->id_tp))
                    ->exists();
                $hasNewGrade = \App\Models\Assessment::whereHas('learningObjectives', function ($query) use ($tp) {
                    $query->where('assessment_tp.id_tp', $tp->id_tp);
                })->whereHas('scores')->exists();
                $hasLegacyGrade = \App\Models\StudentGrade::where('id_tp', $tp->id_tp)->exists();
                return !($hasTaskGrade || $hasNewGrade || $hasLegacyGrade);
            })
            ->map(function ($tp) {
                return [
                    'nama_guru' => $tp->teacher->nama_guru ?? 'Perangkat Global',
                    'nama_kelas' => $tp->classes->pluck('nama_kelas')->implode(', ') ?: 'Semua Kelas',
                    'nama_mapel' => $tp->subject->nama_mapel ?? $tp->cp?->subject?->nama_mapel ?? '—',
                    'deskripsi_tp' => $tp->deskripsi_tp,
                    'no_wa' => $tp->teacher->no_wa ?? null,
                ];
            })->values()->toArray();

        return Inertia::render('Admin/KepatuhanGuru', [
            'no_tp_mapping' => $noTpMapping,
            'empty_grades'  => $emptyGrades,
        ]);
    }
}
