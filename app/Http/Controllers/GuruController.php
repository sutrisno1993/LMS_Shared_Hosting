<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;

use App\Models\Timetable;

use App\Models\LearningObjective;
use App\Models\TeacherSubject;
use App\Models\LearningElement;
use App\Models\LearningTopic;
use App\Models\Atp;
use App\Models\Bab;
use App\Models\SubMateri;
use App\Models\AktivitasPembelajaran;
use App\Models\RencanaPenilaian;
use App\Models\Assessment;
use App\Models\StudentAssessmentScore;
use App\Models\SchoolGradingConfig;
use App\Services\GradingService;
use App\Services\TeacherExcelGradeImportService;
use App\Services\TeacherNotificationService;

class GuruController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        $today = now()->toDateString();
        
        // Get day of week name
        $dayOfWeek = now()->dayOfWeek;
        $days = ['MINGGU', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];
        $hariEnum = $days[$dayOfWeek];

        // Ambil sesi KBM harian untuk guru yang login (terjadwal atau aktual)
        $kbmSessionsRaw = \App\Models\KbmSession::with(['clas', 'subject'])
            ->where('tanggal', $today)
            ->where(function ($query) use ($user) {
                $query->where('id_guru_terjadwal', $user->id_guru)
                      ->orWhere('id_guru_aktual', $user->id_guru);
            })
            ->orderBy('jam_ke')
            ->get();

        // Format data sesuai dengan yang dibutuhkan frontend
        $formattedJadwal = $kbmSessionsRaw->map(function ($session) use ($hariEnum) {
            $shift = $session->clas->shift_operasional ?? 'PAGI';
            
            // Cari JpSchedule untuk menentukan apakah jam pelajaran ini aktif sekarang
            $jp = \App\Models\JpSchedule::where('hari', $hariEnum)
                ->where('shift', $shift)
                ->where('jam_ke', $session->jam_ke)
                ->first();

            $nowTime = now()->toTimeString();
            $isTimeActive = false;
            if ($jp) {
                $isTimeActive = ($nowTime >= $jp->waktu_mulai && $nowTime <= $jp->waktu_selesai);
            }

            // Tambahkan waktu mulai & selesai ke response agar UI bisa menampilkannya
            $jamMulai = $jp ? substr($jp->waktu_mulai, 0, 5) : '-';
            $jamSelesai = $jp ? substr($jp->waktu_selesai, 0, 5) : '-';

            return [
                'id' => $session->id,
                'kelas' => $session->clas->nama_kelas ?? 'Unknown',
                'mapel' => $session->subject->nama_mapel ?? 'Unknown',
                'jam' => 'Jam ke-' . $session->jam_ke,
                'jam_ke' => $session->jam_ke,
                'jamMulai' => $jamMulai,
                'jamSelesai' => $jamSelesai,
                'status_sesi' => $session->status_sesi,
                'status_guru' => $session->status_guru,
                'is_active' => $isTimeActive,
                'shift' => $shift,
                // Sesi terlewat: masih PENDING tapi sudah > 20 menit sejak bel berbunyi
                'is_terlewat' => (
                    $session->status_sesi === 'PENDING' &&
                    $jp !== null &&
                    now()->toTimeString() > date('H:i:s', strtotime($jp->waktu_mulai . ' +20 minutes'))
                ),
                'payload' => $session->status_sesi === 'SCANNING' ? json_encode([
                    'id_kbm_session' => $session->id,
                ]) : null,
            ];
        });

        // Ambil mata pelajaran yang diampu guru secara dinamis
        $mapelDiampu = \App\Models\ClassSubject::with(['clas', 'subject'])
            ->where(function($query) use ($user) {
                $query->where('id_guru_mutlak', $user->id_guru)
                      ->orWhereIn('id_class_subject', \App\Models\Timetable::where('id_guru', $user->id_guru)->pluck('id_class_subject'));
            })
            ->get()
            ->groupBy('id_mapel')
            ->map(function($group) {
                $first = $group->first();
                $kelasNames = $group->map(fn($cs) => $cs->clas->nama_kelas ?? 'Unknown')->unique()->implode(' & ');
                $totalJp = $group->sum('durasi_jp');
                return [
                    'nama' => $first->subject->nama_mapel ?? 'Unknown',
                    'kelas' => $kelasNames,
                    'jp' => $totalJp,
                ];
            })
            ->values();

        // Cek apakah guru ini piket hari ini
        $isPiketToday = false;
        $teacherInfo = \App\Models\Teacher::find($user->id_guru);
        if ($teacherInfo) {
            $piketPagi = is_array($teacherInfo->piket_pagi) ? $teacherInfo->piket_pagi : [];
            $piketSiang = is_array($teacherInfo->piket_siang) ? $teacherInfo->piket_siang : [];
            if (in_array($hariEnum, $piketPagi) || in_array($hariEnum, $piketSiang)) {
                $isPiketToday = true;
            }
        }

        // Data Mode Sederhana (On-Demand berdasarkan Guru Utama id_guru_mutlak)
        $operationMode = \App\Models\AppSetting::current()->operation_mode ?? 'PRO';

        $todayClassSessions = \App\Models\KbmSession::with(['guruAktual'])
            ->where('tanggal', $today)
            ->whereNotIn('status_sesi', ['KOSONG'])
            ->get();

        $simpleAllocations = \App\Models\ClassSubject::with(['clas', 'subject'])
            ->where('id_guru_mutlak', $user->id_guru)
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->get()
            ->map(function ($cs) use ($todayClassSessions, $user) {
                $sessionsForAlloc = $todayClassSessions
                    ->where('id_kelas', $cs->id_kelas)
                    ->where('id_mapel', $cs->id_mapel);

                // Prioritaskan sesi milik guru sendiri (aktual atau terjadwal); dukung multi-guru produktif
                $todaySession = $sessionsForAlloc->first(function ($s) use ($user) {
                    return (int) $s->id_guru_aktual === (int) $user->id_guru
                        || (int) $s->id_guru_terjadwal === (int) $user->id_guru;
                });

                $isInvalOther = $todaySession
                    && (int) $todaySession->id_guru_terjadwal === (int) $user->id_guru
                    && (int) $todaySession->id_guru_aktual !== (int) $user->id_guru;

                return [
                    'id_class_subject' => $cs->id_class_subject,
                    'id_kelas' => $cs->id_kelas,
                    'nama_kelas' => $cs->clas->nama_kelas ?? 'Unknown',
                    'shift' => $cs->clas->shift_operasional ?? 'PAGI',
                    'id_mapel' => $cs->id_mapel,
                    'nama_mapel' => $cs->subject->nama_mapel ?? 'Unknown',
                    'durasi_jp' => $cs->durasi_jp ?? 1,
                    'today_session_id' => $todaySession?->id,
                    'today_status' => $todaySession?->status_sesi,
                    'is_inval_other' => $isInvalOther,
                    'inval_guru_nama' => $isInvalOther ? ($todaySession->guruAktual->nama_guru ?? 'Guru Pengganti') : null,
                ];
            })
            ->sortBy('nama_kelas')
            ->values();

        // Sesi Inval hari ini yang ditugaskan Admin kepada guru ini (meski bukan guru mutlak)
        $invalSessionsToday = \App\Models\KbmSession::with(['clas', 'subject', 'guruTerjadwal'])
            ->where('tanggal', $today)
            ->where('id_guru_aktual', $user->id_guru)
            ->where(function ($q) use ($user) {
                $q->whereNull('id_guru_terjadwal')
                  ->orWhere('id_guru_terjadwal', '!=', $user->id_guru);
            })
            ->whereNotIn('status_sesi', ['KOSONG'])
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'nama_kelas' => $s->clas->nama_kelas ?? 'Unknown',
                    'nama_mapel' => $s->subject->nama_mapel ?? 'Unknown',
                    'jumlah_jp' => $s->jumlah_jp ?? 1,
                    'status_sesi' => $s->status_sesi,
                    'guru_utama' => $s->guruTerjadwal->nama_guru ?? '-',
                ];
            })
            ->values();

        // Statistik Mengajar Bulan Ini (Realisasi Aktual)
        $startOfMonth = now()->startOfMonth()->toDateString();
        $endOfMonth = now()->endOfMonth()->toDateString();
        $monthSessions = \App\Models\KbmSession::whereBetween('tanggal', [$startOfMonth, $endOfMonth])
            ->where('id_guru_aktual', $user->id_guru)
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->get();

        $simpleStats = [
            'pertemuan_bulan_ini' => $monthSessions->count(),
            'jp_bulan_ini' => (int) $monthSessions->sum(fn ($s) => $s->jumlah_jp ?? 1),
            'target_jp_mingguan' => (int) $simpleAllocations->sum('durasi_jp'),
        ];

        $activeSessionsToday = $kbmSessionsRaw
            ->where('status_sesi', 'AKTIF')
            ->map(fn ($s) => [
                'id' => $s->id,
                'nama_kelas' => $s->clas->nama_kelas ?? 'Unknown',
                'nama_mapel' => $s->subject->nama_mapel ?? 'Unknown',
                'waktu_mulai' => $s->waktu_scan_masuk ? $s->waktu_scan_masuk->format('H:i') : '-',
            ])
            ->values();

        $notifService = app(TeacherNotificationService::class);
        $ungradedTasks = $notifService->getUngradedTasks((int) $user->id_guru, 5);
        $missingTpMaterialsSummary = $notifService->getMissingTpMaterialsSummary((int) $user->id_guru, 3);
        $missingProductiveCpClaims = app(\App\Services\CpTpLearningService::class)
            ->getMissingProductiveCpClaims((int) $user->id_guru)
            ->values();

        return Inertia::render('Guru/Dashboard', [
            'jadwal' => $formattedJadwal,
            'mapelDiampu' => $mapelDiampu,
            'isPiketToday' => $isPiketToday,
            'operationMode' => $operationMode,
            'simpleAllocations' => $simpleAllocations,
            'invalSessionsToday' => $invalSessionsToday,
            'activeSessionsToday' => $activeSessionsToday,
            'ungradedTasks' => $ungradedTasks,
            'missingTpMaterialsSummary' => $missingTpMaterialsSummary,
            'missingProductiveCpClaims' => $missingProductiveCpClaims,
            'simpleStats' => $simpleStats,
        ]);
    }

    public function kbmStatus($id)
    {
        $session = \App\Models\KbmSession::find($id);
        if (!$session) {
            return response()->json(['status' => 'ERROR'], 404);
        }
        return response()->json(['status_sesi' => $session->status_sesi]);
    }

    public function sesiKbm($id)
    {
        $user = Auth::user();
        
        $session = \App\Models\KbmSession::with(['clas', 'subject'])->findOrFail($id);
        
        // Ambil bank soal yang relevan untuk mapel ini
        $questionBanks = \App\Models\QuestionBank::withCount('questions')
            ->where('id_guru', $user->id_guru)
            ->where('id_mapel', $session->id_mapel)
            ->get();

        // Ambil absensi harian kelas untuk tanggal sesi ini agar guru melihat status pagi siswa
        $sessionDateStr = $session->tanggal instanceof \Carbon\Carbon
            ? $session->tanggal->toDateString()
            : substr((string) $session->tanggal, 0, 10);

        $dailyMap = \App\Models\StudentDailyAttendance::where('id_kelas', $session->id_kelas)
            ->where('tanggal', $sessionDateStr)
            ->get()
            ->keyBy('id_siswa');

        // Ambil data siswa di kelas ini beserta status absensinya
        $students = \App\Models\Student::where('id_kelas', $session->id_kelas)
            ->orderBy('nama_siswa')
            ->get()
            ->map(function ($s) use ($id, $dailyMap) {
                $attendance = \App\Models\StudentAttendance::where('id_kbm_session', $id)
                    ->where('id_siswa', $s->id_siswa)
                    ->first();
                $daily = $dailyMap->get($s->id_siswa);
                $defaultStatus = $daily ? $daily->status : 'HADIR';
                
                return [
                    'id' => $s->id_siswa,
                    'nama' => $s->nama_siswa,
                    'nis' => $s->nis,
                    'status' => $attendance ? $attendance->status : $defaultStatus,
                    'metode' => $attendance ? $attendance->metode : null,
                    'waktu' => $attendance && $attendance->waktu_presensi ? $attendance->waktu_presensi->format('H:i') : null,
                    'daily_status' => $daily?->status,
                    'daily_terlambat' => $daily ? (bool) $daily->is_terlambat : false,
                    'daily_keterangan' => $daily?->keterangan,
                ];
            });

        $sessionPayload = array_merge($session->toArray(), [
            'kelas' => $session->clas->nama_kelas ?? 'Unknown',
            'mapel' => $session->subject->nama_mapel ?? 'Unknown',
        ]);

        // Opsi Perangkat Pembelajaran (CP, Materi CP, TP + Slot, & Tugas Kelas — difilter sesuai Tahun Ajaran & Semester Aktif)
        $setting = \App\Models\AppSetting::current();
        $activeSemester = $setting->active_semester ?? 'GANJIL';
        $activeYear = $setting->academic_year ?? '2026/2027';

        $cpsRaw = \App\Models\CurriculumCp::with([
            'materials:id_cp_material,id_cp,judul_materi',
            'tps' => fn ($q) => $q->orderBy('urutan')->with([
                'slots' => fn ($sq) => $sq->orderBy('urutan'),
            ]),
        ])
            ->where('id_mapel', $session->id_mapel)
            ->where('semester', $activeSemester)
            ->where('academic_year', $activeYear)
            ->where(function ($q) use ($user) {
                $q->where('is_global', true)
                    ->orWhereNull('is_global')
                    ->orWhere('id_guru', (int) $user->id_guru);
            })
            ->orderBy('urutan')
            ->get(['id_cp', 'id_guru', 'is_global', 'kode_cp', 'elemen', 'judul_cp', 'fase']);

        $cpOwnersMap = \App\Models\CpClassTeacher::with('teacher:id_guru,nama_guru')
            ->where('id_kelas', $session->id_kelas)
            ->whereIn('id_cp', $cpsRaw->pluck('id_cp'))
            ->get()
            ->keyBy('id_cp');

        $isTeamTeaching = app(\App\Services\CpTpLearningService::class)
            ->isMultiTeacherClassSubject((int) $session->id_kelas, (int) $session->id_mapel);

        $tasksForSession = \App\Models\Assignment::with('tp:id_tp,id_cp,kode_tp')
            ->withCount([
                'submissions as submitted_count' => fn ($sq) => $sq->whereNotNull('first_submitted_at'),
                'submissions as graded_count' => fn ($sq) => $sq->where('status', 'DINILAI')->whereNotNull('nilai'),
            ])
            ->where('id_kelas', $session->id_kelas)
            ->where('id_mapel', $session->id_mapel)
            ->where(function ($q) use ($activeSemester) {
                $q->where('semester', $activeSemester)->orWhereNull('semester');
            })
            ->orderBy('id_tp')
            ->orderBy('urutan_tp')
            ->orderByDesc('id_tugas')
            ->get()
            ->map(fn ($a) => [
                'id_tugas' => $a->id_tugas,
                'id_slot' => $a->id_slot,
                'id_tp' => $a->id_tp,
                'id_cp' => $a->tp?->id_cp ? (int) $a->tp->id_cp : null,
                'id_guru' => (int) $a->id_guru,
                'id_kbm_session' => $a->id_kbm_session ? (int) $a->id_kbm_session : null,
                'is_mine' => (int) $a->id_guru === (int) $user->id_guru,
                'tp_kode' => $a->tp?->kode_tp,
                'urutan_tp' => $a->urutan_tp,
                'judul' => $a->judul,
                'jenis_kegiatan' => $a->jenis_kegiatan,
                'fungsi_asesmen' => $a->fungsi_asesmen,
                'bentuk_bukti' => $a->bentuk_bukti,
                'status' => $a->status,
                'deadline_mode' => $a->deadline_mode ?? ($a->has_deadline ? 'TANGGAL' : 'TANPA_BATAS'),
                'has_deadline' => (bool) $a->has_deadline,
                'allow_late_submit' => $a->allow_late_submit !== false,
                'deadline_display' => $a->has_deadline && $a->deadline ? $a->deadline->format('d M Y H:i') : null,
                'submitted_count' => (int) $a->submitted_count,
                'graded_count' => (int) $a->graded_count,
            ])
            ->values();

        $cpIdsWithTasks = $tasksForSession->pluck('id_cp')->filter()->unique()->all();
        $tpProgressMap = app(\App\Services\CpTpLearningService::class)
            ->getTeacherTpProgressMapForCpList($cpsRaw, (int) $session->id_kelas);

        $cpsForSession = $cpsRaw->map(function ($cp) use ($cpOwnersMap, $user, $cpIdsWithTasks, $tpProgressMap) {
            $owner = $cpOwnersMap->get($cp->id_cp);
            $ownerId = $owner ? (int) $owner->id_guru : null;
            $isOwnedByMe = $ownerId !== null && $ownerId === (int) $user->id_guru;
            $isLockedByOther = $ownerId !== null && $ownerId !== (int) $user->id_guru;
            $hasTasks = in_array((int) $cp->id_cp, $cpIdsWithTasks, true);

            return [
                'id_cp' => $cp->id_cp,
                'kode_cp' => $cp->kode_cp,
                'elemen' => $cp->elemen,
                'judul_cp' => $cp->judul_cp,
                'fase' => $cp->fase,
                'materials' => $cp->materials,
                'tps' => $cp->tps->map(function ($tp) use ($tpProgressMap) {
                    $arr = $tp->toArray();
                    $arr['teacher_progress'] = $tpProgressMap[(int) $tp->id_tp] ?? null;
                    return $arr;
                })->values(),
                'owner_guru_id' => $ownerId,
                'owner_guru_name' => $owner?->teacher?->nama_guru,
                'is_owned_by_me' => $isOwnedByMe,
                'is_locked_by_other' => $isLockedByOther,
                'can_release' => $isOwnedByMe && !$hasTasks,
            ];
        })->values();

        // Smart auto-select Elemen/CP milik guru bila sesi belum memilih CP
        $suggestedCpId = $session->id_cp ? (int) $session->id_cp : null;
        if (!$suggestedCpId) {
            $lastCpId = \App\Models\KbmSession::where('id_kelas', $session->id_kelas)
                ->where('id_mapel', $session->id_mapel)
                ->where('id_guru_aktual', $user->id_guru)
                ->whereNotNull('id_cp')
                ->orderByDesc('id')
                ->value('id_cp');

            $lastCpEntry = $lastCpId ? $cpsForSession->firstWhere('id_cp', (int) $lastCpId) : null;
            if ($lastCpEntry && !$lastCpEntry['is_locked_by_other']) {
                $suggestedCpId = (int) $lastCpEntry['id_cp'];
            } else {
                $ownedCps = $cpsForSession->where('is_owned_by_me', true)->values();
                if ($ownedCps->count() === 1) {
                    $suggestedCpId = (int) $ownedCps->first()['id_cp'];
                }
            }
        }

        $taughtTpStats = \App\Models\KbmSession::where('id_kelas', $session->id_kelas)
            ->where('id_mapel', $session->id_mapel)
            ->where('id', '!=', $session->id)
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->whereNotNull('id_tp')
            ->selectRaw('id_tp, COUNT(*) as taught_count, MAX(tanggal) as last_taught_at')
            ->groupBy('id_tp')
            ->get()
            ->mapWithKeys(fn ($row) => [
                (int) $row->id_tp => [
                    'taught_count' => (int) $row->taught_count,
                    'last_taught_display' => $row->last_taught_at
                        ? \Carbon\Carbon::parse($row->last_taught_at)->format('d M')
                        : '',
                ],
            ]);

        return Inertia::render('Guru/SesiKBM', [
            'sessionId' => $id,
            'session' => $sessionPayload,
            'questionBanks' => $questionBanks,
            'students' => $students,
            'totalStudents' => $students->count(),
            'isTeamTeaching' => $isTeamTeaching,
            'suggestedCpId' => $suggestedCpId,
            'taughtTpStats' => $taughtTpStats,
            'perangkatOptions' => [
                'cps' => $cpsForSession,
                'tasks' => $tasksForSession,
            ],
        ]);
    }

    public function pemetaanMateri()
    {
        $user = Auth::user();
        
        // Ambil daftar kelas & mapel yang diajar guru ini (mutlak & terjadwal di timetable)
        $kelasMapelList = \App\Models\ClassSubject::with(['clas', 'subject'])
            ->where(function($query) use ($user) {
                $query->where('id_guru_mutlak', $user->id_guru)
                      ->orWhereIn('id_class_subject', \App\Models\Timetable::where('id_guru', $user->id_guru)->pluck('id_class_subject'));
            })
            ->get()
            ->map(function($cs) {
                return [
                    'id_kelas' => $cs->id_kelas,
                    'nama_kelas' => $cs->clas->nama_kelas ?? 'Unknown',
                    'tingkat' => $cs->clas->tingkat ?? 'Unknown',
                    'id_mapel' => $cs->id_mapel,
                    'nama_mapel' => $cs->subject->nama_mapel ?? 'Unknown',
                    'kkm' => $cs->subject->kkm ?? 75,
                ];
            })
            ->unique(function($item) {
                return $item['id_kelas'] . '-' . $item['id_mapel'];
            })
            ->values();

        $mapelIds = $kelasMapelList->pluck('id_mapel')->unique();
        $kelasIds = $kelasMapelList->pluck('id_kelas')->unique();

        // Ambil daftar Elemen beserta ATPs, TPs, dan Babs
        $elementsList = LearningElement::with(['subject', 'atps.learningObjectives.classes', 'atps.learningObjectives.babs'])
            ->where('id_guru', $user->id_guru)
            ->whereIn('id_mapel', $mapelIds)
            ->get();

        // Ambil Bab List untuk mapel-mapel yang diampu
        $babsList = Bab::with(['subject', 'learningObjectives.classes', 'subMateris.aktivitasPembelajarans', 'rencanaPenilaians'])
            ->whereIn('id_mapel', $mapelIds)
            ->orderBy('urutan')
            ->get();

        // Ambil Asesmen (Assessments) untuk kelas & mapel yang diampu
        $assessmentsList = Assessment::with(['learningObjectives', 'rencanaPenilaian'])
            ->whereIn('id_mapel', $mapelIds)
            ->whereIn('id_kelas', $kelasIds)
            ->where('id_guru', $user->id_guru)
            ->get();

        // Konfigurasi pembobotan aktif
        $gradingConfigs = SchoolGradingConfig::where('is_active', true)->get();

        return Inertia::render('Guru/PemetaanMateri', [
            'kelasMapelList' => $kelasMapelList,
            'elementsList' => $elementsList,
            'babsList' => $babsList,
            'assessmentsList' => $assessmentsList,
            'gradingConfigs' => $gradingConfigs,
        ]);
    }

    public function copyMapping(Request $request)
    {
        $request->validate([
            'id_mapel' => 'required',
            'source_kelas_id' => 'required',
            'target_kelas_id' => 'required',
        ]);

        $user = Auth::user();
        $idGuru = $user->id_guru;
        $idMapel = $request->id_mapel;
        $sourceKelasId = $request->source_kelas_id;
        $targetKelasId = $request->target_kelas_id;

        $sourceClass = \App\Models\Clas::find($sourceKelasId);
        $targetClass = \App\Models\Clas::find($targetKelasId);

        if (!$sourceClass || !$targetClass || $sourceClass->tingkat !== $targetClass->tingkat) {
            return redirect()->back()->withErrors(['message' => 'Penyalinan pemetaan hanya diperbolehkan untuk kelas pada tingkat (grade) yang sama.']);
        }

        // 1. Dapatkan semua id_tp dari mapel & guru ini yang terhubung ke source_kelas_id
        $tpIds = \Illuminate\Support\Facades\DB::table('learning_objectives')
            ->join('learning_objective_class', 'learning_objectives.id_tp', '=', 'learning_objective_class.id_tp')
            ->where('learning_objectives.id_mapel', $idMapel)
            ->where('learning_objectives.id_guru', $idGuru)
            ->where('learning_objective_class.id_kelas', $sourceKelasId)
            ->pluck('learning_objectives.id_tp');

        if ($tpIds->isEmpty()) {
            return redirect()->back()->withErrors(['message' => 'Tidak ada pemetaan materi (TP) di kelas sumber.']);
        }

        // 2. Hubungkan target_kelas_id ke TPs ini
        foreach ($tpIds as $idTp) {
            \Illuminate\Support\Facades\DB::table('learning_objective_class')->insertOrIgnore([
                'id_tp' => $idTp,
                'id_kelas' => $targetKelasId,
            ]);
        }

        return redirect()->back()->with('message', 'Pemetaan materi berhasil disalin.');
    }

    public function simpanPemetaanMateri(Request $request)
    {
        $request->validate([
            'id_element' => 'nullable|exists:learning_elements,id_element',
            'id_mapel' => 'required|exists:subjects,id_mapel',
            'nama_elemen' => 'required|string|max:255',
            'deskripsi_cp' => 'required|string',
        ]);

        $user = Auth::user();

        $element = LearningElement::updateOrCreate(
            ['id_element' => $request->id_element, 'id_guru' => $user->id_guru],
            [
                'id_guru' => $user->id_guru,
                'id_mapel' => $request->id_mapel,
                'nama_elemen' => $request->nama_elemen,
                'deskripsi_cp' => $request->deskripsi_cp,
            ]
        );

        return redirect()->back()->with('message', 'Capaian Pembelajaran (CP) berhasil disimpan.');
    }

    public function hapusElement($id_element)
    {
        $user = Auth::user();
        $element = LearningElement::where('id_guru', $user->id_guru)->findOrFail($id_element);
        $element->delete();

        return redirect()->back()->with('message', 'Capaian Pembelajaran (CP) berhasil dihapus.');
    }

    public function simpanAtp(Request $request)
    {
        $request->validate([
            'id_atp' => 'nullable|exists:atps,id_atp',
            'id_element' => 'required|exists:learning_elements,id_element',
            'kode_atp' => 'required|string|max:50',
            'deskripsi_atp' => 'required|string',
            'urutan' => 'nullable|integer',
            'tps' => 'nullable|array',
        ]);

        $atp = Atp::updateOrCreate(
            ['id_atp' => $request->id_atp],
            [
                'id_element' => $request->id_element,
                'kode_atp' => $request->kode_atp,
                'deskripsi_atp' => $request->deskripsi_atp,
                'urutan' => $request->urutan ?? 1,
            ]
        );

        // Jika ada TP dikirim sekalian
        if ($request->has('tps')) {
            $savedTpIds = [];
            foreach ($request->tps as $tpData) {
                $tp = LearningObjective::updateOrCreate(
                    ['id_tp' => $tpData['id_tp'] ?? null],
                    [
                        'id_atp' => $atp->id_atp,
                        'kode_tp' => $tpData['kode_tp'],
                        'deskripsi_tp' => $tpData['deskripsi_tp'],
                        'semester' => $tpData['semester'] ?? 'GANJIL',
                    ]
                );
                $savedTpIds[] = $tp->id_tp;
                if (isset($tpData['target_kelas'])) {
                    $tp->classes()->sync($tpData['target_kelas']);
                }
            }
            // Hapus TP di bawah ATP ini yang tidak dikirimkan lagi
            if ($request->id_atp) {
                LearningObjective::where('id_atp', $atp->id_atp)
                    ->whereNotIn('id_tp', $savedTpIds)
                    ->delete();
            }
        }

        return redirect()->back()->with('message', 'Alur Tujuan Pembelajaran (ATP) berhasil disimpan.');
    }

    public function hapusAtp($id_atp)
    {
        $atp = Atp::findOrFail($id_atp);
        $atp->delete();
        return redirect()->back()->with('message', 'Alur Tujuan Pembelajaran (ATP) berhasil dihapus.');
    }

    public function simpanBab(Request $request)
    {
        $request->validate([
            'id_bab' => 'nullable|exists:babs,id_bab',
            'id_mapel' => 'required|exists:subjects,id_mapel',
            'nama_bab' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'urutan' => 'nullable|integer',
            'semester' => 'required|in:GANJIL,GENAP',
            'tp_ids' => 'nullable|array',
        ]);

        $bab = Bab::updateOrCreate(
            ['id_bab' => $request->id_bab],
            [
                'id_mapel' => $request->id_mapel,
                'nama_bab' => $request->nama_bab,
                'deskripsi' => $request->deskripsi,
                'urutan' => $request->urutan ?? 1,
                'semester' => $request->semester,
            ]
        );

        if ($request->has('tp_ids')) {
            $bab->learningObjectives()->sync($request->tp_ids);
        }

        return redirect()->back()->with('message', 'Bab/Modul berhasil disimpan.');
    }

    public function hapusBab($id_bab)
    {
        $bab = Bab::findOrFail($id_bab);
        $bab->delete();
        return redirect()->back()->with('message', 'Bab/Modul berhasil dihapus.');
    }

    public function linkTpToBab(Request $request)
    {
        $request->validate([
            'id_bab' => 'required|exists:babs,id_bab',
            'tp_ids' => 'required|array',
        ]);

        $bab = Bab::findOrFail($request->id_bab);
        $bab->learningObjectives()->sync($request->tp_ids);

        return redirect()->back()->with('message', 'Tujuan Pembelajaran berhasil dipetakan ke Bab.');
    }

    public function simpanSubMateri(Request $request)
    {
        $request->validate([
            'id_sub_materi' => 'nullable|exists:sub_materis,id_sub_materi',
            'id_bab' => 'required|exists:babs,id_bab',
            'judul' => 'required|string|max:255',
            'tipe' => 'required|in:ARTIKEL,PDF,VIDEO,PPT,LINK,YOUTUBE,HTML',
            'konten' => 'nullable|string',
            'file' => 'nullable|file|max:20480', // Max 20MB
            'urutan' => 'nullable|integer',
        ]);

        $data = $request->only(['id_bab', 'judul', 'tipe', 'konten', 'urutan']);
        $data['urutan'] = $data['urutan'] ?? 1;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $fileName = time() . '_' . $file->getClientOriginalName();
            $dirPath = public_path('uploads/materi');
            if (!file_exists($dirPath)) {
                mkdir($dirPath, 0755, true);
            }
            $file->move($dirPath, $fileName);
            $data['file_path'] = '/uploads/materi/' . $fileName;
        }

        SubMateri::updateOrCreate(['id_sub_materi' => $request->id_sub_materi], $data);

        return redirect()->back()->with('message', 'Sub Materi berhasil disimpan.');
    }

    public function hapusSubMateri($id_sub_materi)
    {
        $sub = SubMateri::findOrFail($id_sub_materi);
        $sub->delete();
        return redirect()->back()->with('message', 'Sub Materi berhasil dihapus.');
    }

    public function simpanAktivitas(Request $request)
    {
        $request->validate([
            'id_aktivitas' => 'nullable|exists:aktivitas_pembelajarans,id_aktivitas',
            'id_sub_materi' => 'required|exists:sub_materis,id_sub_materi',
            'nama_aktivitas' => 'required|string|max:255',
            'tipe_aktivitas' => 'required|in:MEMBACA,MENONTON,DISKUSI,UPLOAD_TUGAS,PRAKTIK,QUIZ',
            'deskripsi' => 'nullable|string',
            'status_wajib' => 'required|boolean',
        ]);

        AktivitasPembelajaran::updateOrCreate(
            ['id_aktivitas' => $request->id_aktivitas],
            $request->all()
        );

        return redirect()->back()->with('message', 'Aktivitas Pembelajaran berhasil disimpan.');
    }

    public function hapusAktivitas($id_aktivitas)
    {
        $akt = AktivitasPembelajaran::findOrFail($id_aktivitas);
        $akt->delete();
        return redirect()->back()->with('message', 'Aktivitas Pembelajaran berhasil dihapus.');
    }

    public function simpanRencanaPenilaian(Request $request)
    {
        $request->validate([
            'id_bab' => 'required|exists:babs,id_bab',
            'jumlah_formatif' => 'required|integer|min:0',
            'jumlah_sumatif' => 'required|integer|min:0',
        ]);

        RencanaPenilaian::updateOrCreate(
            ['id_bab' => $request->id_bab],
            $request->only(['id_bab', 'jumlah_formatif', 'jumlah_sumatif'])
        );

        return redirect()->back()->with('message', 'Rencana Penilaian berhasil disimpan.');
    }

    public function generateDraftAsesmen(Request $request)
    {
        $request->validate([
            'id_bab' => 'required|exists:babs,id_bab',
            'id_kelas' => 'required|exists:classes,id_kelas',
            'id_mapel' => 'required|exists:subjects,id_mapel',
        ]);

        $user = Auth::user();
        $idBab = $request->id_bab;
        $idKelas = $request->id_kelas;
        $idMapel = $request->id_mapel;

        $bab = Bab::findOrFail($idBab);
        $planner = RencanaPenilaian::where('id_bab', $idBab)->first();
        if (!$planner) {
            return redirect()->back()->with('error', 'Rencana Penilaian belum ditentukan.');
        }

        // Ambil semua asesmen yang sudah ada
        $existingAssessments = Assessment::where([
            'id_bab' => $idBab,
            'id_kelas' => $idKelas,
            'id_mapel' => $idMapel
        ])->get();

        // Pisahkan asesmen yang sudah memiliki nilai vs belum memiliki nilai
        $gradedAssessments = $existingAssessments->filter(function ($assessment) {
            return StudentAssessmentScore::where('id_assessment', $assessment->id_assessment)
                ->whereNotNull('nilai')
                ->exists();
        });

        $ungradedAssessments = $existingAssessments->reject(function ($assessment) {
            return StudentAssessmentScore::where('id_assessment', $assessment->id_assessment)
                ->whereNotNull('nilai')
                ->exists();
        });

        // Jumlah target formatif & sumatif
        $targetFormatif = max(0, $planner->jumlah_formatif);
        $targetSumatif = max(0, $planner->jumlah_sumatif);

        // --- SESUAIKAN FORMATIF ---
        $currentFormatifAssessments = $existingAssessments->where('kategori', 'FORMATIF')->values();
        $currentFormatifCount = $currentFormatifAssessments->count();

        if ($currentFormatifCount < $targetFormatif) {
            // Tambahkan draf baru
            $toAdd = $targetFormatif - $currentFormatifCount;
            for ($i = 0; $i < $toAdd; $i++) {
                $num = $currentFormatifCount + $i + 1;
                Assessment::create([
                    'id_rencana' => $planner->id_rencana,
                    'id_bab' => $idBab,
                    'id_kelas' => $idKelas,
                    'id_mapel' => $idMapel,
                    'id_guru' => $user->id_guru,
                    'nama_asesmen' => 'Formatif ' . $num . ' (Bab ' . $bab->urutan . ')',
                    'kategori' => 'FORMATIF',
                    'bentuk_asesmen' => 'Tugas',
                    'status' => 'DRAFT',
                    'semester' => $bab->semester,
                ]);
            }
        } elseif ($currentFormatifCount > $targetFormatif) {
            // Hapus draf kosong yang berlebih
            $toRemove = $currentFormatifCount - $targetFormatif;
            $ungradedFormatif = $ungradedAssessments->where('kategori', 'FORMATIF')->values();
            for ($i = 0; $i < min($toRemove, $ungradedFormatif->count()); $i++) {
                $ungradedFormatif[$i]->delete();
            }
        }

        // --- SESUAIKAN SUMATIF ---
        $currentSumatifAssessments = $existingAssessments->where('kategori', 'SUMATIF')->values();
        $currentSumatifCount = $currentSumatifAssessments->count();

        if ($currentSumatifCount < $targetSumatif) {
            // Tambahkan draf baru
            $toAdd = $targetSumatif - $currentSumatifCount;
            for ($i = 0; $i < $toAdd; $i++) {
                $num = $currentSumatifCount + $i + 1;
                Assessment::create([
                    'id_rencana' => $planner->id_rencana,
                    'id_bab' => $idBab,
                    'id_kelas' => $idKelas,
                    'id_mapel' => $idMapel,
                    'id_guru' => $user->id_guru,
                    'nama_asesmen' => 'Sumatif ' . $num . ' (Bab ' . $bab->urutan . ')',
                    'kategori' => 'SUMATIF',
                    'bentuk_asesmen' => 'Sumatif Lingkup Materi',
                    'status' => 'DRAFT',
                    'semester' => $bab->semester,
                ]);
            }
        } elseif ($currentSumatifCount > $targetSumatif) {
            // Hapus draf kosong yang berlebih
            $toRemove = $currentSumatifCount - $targetSumatif;
            $ungradedSumatif = $ungradedAssessments->where('kategori', 'SUMATIF')->values();
            for ($i = 0; $i < min($toRemove, $ungradedSumatif->count()); $i++) {
                $ungradedSumatif[$i]->delete();
            }
        }

        return redirect()->back()->with('message', 'Draf asesmen berhasil dibuat dan disesuaikan.');
    }

    public function simpanAsesmen(Request $request)
    {
        $request->validate([
            'id_assessment' => 'nullable|exists:assessments,id_assessment',
            'id_bab' => 'required|exists:babs,id_bab',
            'id_kelas' => 'required|exists:classes,id_kelas',
            'id_mapel' => 'required|exists:subjects,id_mapel',
            'nama_asesmen' => 'required|string|max:255',
            'kategori' => 'required|in:FORMATIF,SUMATIF',
            'bentuk_asesmen' => 'required|string',
            'tanggal' => 'nullable|date',
            'deskripsi' => 'nullable|string',
            'status' => 'required|in:DRAFT,AKTIF,SELESAI',
            'tp_ids' => 'required|array',
        ]);

        $user = Auth::user();
        $bab = Bab::findOrFail($request->id_bab);

        $assessment = Assessment::updateOrCreate(
            ['id_assessment' => $request->id_assessment],
            [
                'id_bab' => $request->id_bab,
                'id_kelas' => $request->id_kelas,
                'id_mapel' => $request->id_mapel,
                'id_guru' => $user->id_guru,
                'nama_asesmen' => $request->nama_asesmen,
                'kategori' => $request->kategori,
                'bentuk_asesmen' => $request->bentuk_asesmen,
                'tanggal' => $request->tanggal,
                'deskripsi' => $request->deskripsi,
                'status' => $request->status,
                'semester' => $bab->semester,
            ]
        );

        $assessment->learningObjectives()->sync($request->tp_ids);

        return redirect()->back()->with('message', 'Asesmen berhasil disimpan.');
    }

    public function hapusAsesmen($id_assessment)
    {
        $assessment = Assessment::findOrFail($id_assessment);
        
        $hasScores = StudentAssessmentScore::where('id_assessment', $id_assessment)->whereNotNull('nilai')->exists();
        if ($hasScores) {
            return redirect()->back()->with('error', 'Gagal: Asesmen sudah memiliki nilai siswa.');
        }

        $assessment->delete();
        return redirect()->back()->with('message', 'Asesmen berhasil dihapus.');
    }

    public function simpanNilaiAsesmen(Request $request)
    {
        $request->validate([
            'id_assessment' => 'required|exists:assessments,id_assessment',
            'students' => 'required|array',
            'students.*.id_siswa' => 'required|exists:students,id_siswa',
            'students.*.nilai' => 'nullable|numeric|min:0|max:100',
            'students.*.catatan' => 'nullable|string',
        ]);

        $idAssessment = $request->id_assessment;
        $assessment = Assessment::findOrFail($idAssessment);

        foreach ($request->students as $studentData) {
            if ($studentData['nilai'] === null || $studentData['nilai'] === '') {
                StudentAssessmentScore::where('id_assessment', $idAssessment)
                    ->where('id_siswa', $studentData['id_siswa'])
                    ->delete();
            } else {
                StudentAssessmentScore::updateOrCreate(
                    [
                        'id_assessment' => $idAssessment,
                        'id_siswa' => $studentData['id_siswa'],
                    ],
                    [
                        'nilai' => $studentData['nilai'],
                        'catatan' => $studentData['catatan'] ?? null,
                    ]
                );
            }
        }

        if ($assessment->status !== 'SELESAI') {
            $assessment->status = 'SELESAI';
            $assessment->save();
        }

        return redirect()->back()->with('message', 'Semua nilai asesmen berhasil disimpan.');
    }

    public function hapusPemetaanMateri($id_tp)
    {
        $user = Auth::user();
        $tp = LearningObjective::where('id_guru', $user->id_guru)->findOrFail($id_tp);
        $tp->delete();

        return redirect()->back()->with('message', 'Tujuan Pembelajaran berhasil dihapus.');
    }

    public function nilaiSumatif(Request $request)
    {
        return redirect()->route('guru.nilai-akhir');
    }

    public function simpanNilaiSumatif(Request $request)
    {
        return redirect()->route('guru.nilai-akhir');
    }

    public function nilaiAkhir(Request $request)
    {
        $user = Auth::user();

        // 1. Ambil daftar kelas aktif & mapel yang diajar oleh guru ini
        $timetableCsIds = \App\Models\Timetable::where('id_guru', $user->id_guru)->pluck('id_class_subject');
        $kelasMapelList = \App\Models\ClassSubject::with(['clas', 'subject'])
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->where(function ($query) use ($user, $timetableCsIds) {
                $query->where('id_guru_mutlak', $user->id_guru);
                if ($timetableCsIds->isNotEmpty()) {
                    $query->orWhereIn('id_class_subject', $timetableCsIds);
                }
            })
            ->get();

        $mapelList = $kelasMapelList->pluck('subject')
            ->filter()
            ->unique('id_mapel')
            ->sortBy('nama_mapel')
            ->values();

        $requestedMapel = $request->input('id_mapel');
        $selectedMapel = $mapelList->contains('id_mapel', (int) $requestedMapel)
            ? (int) $requestedMapel
            : ($mapelList->first()?->id_mapel ? (int) $mapelList->first()->id_mapel : null);

        // Filter kelasList hanya untuk kelas yang dialokasikan pada selectedMapel yang diampu guru ini
        $kelasList = $kelasMapelList
            ->filter(fn ($cs) => (int) $cs->id_mapel === (int) $selectedMapel)
            ->pluck('clas')
            ->filter()
            ->unique('id_kelas')
            ->sortBy('nama_kelas')
            ->values();

        $requestedKelas = $request->input('id_kelas');
        $selectedKelas = $kelasList->contains('id_kelas', (int) $requestedKelas)
            ? (int) $requestedKelas
            : ($kelasList->first()?->id_kelas ? (int) $kelasList->first()->id_kelas : null);

        $allocationsMap = $kelasMapelList
            ->filter(fn ($cs) => $cs->clas && $cs->subject)
            ->groupBy('id_mapel')
            ->map(fn ($group) => $group->pluck('clas')
                ->filter()
                ->unique('id_kelas')
                ->sortBy('nama_kelas')
                ->map(fn ($c) => [
                    'id_kelas' => (int) $c->id_kelas,
                    'nama_kelas' => $c->nama_kelas,
                ])
                ->values())
            ->all();

        $midSemesterData = null;
        $endSemesterData = null;
        $kkm = 75;

        $assessments = [];
        $babs = [];
        $tps = [];

        if ($selectedKelas && $selectedMapel) {
            $subject = \App\Models\Subject::find($selectedMapel);
            if ($subject) {
                $kkm = $subject->kkm;
            }

            $gradingService = new GradingService();
            $midSemesterData = $gradingService->calculateMidSemesterGrades($selectedKelas, $selectedMapel);
            $endSemesterData = $gradingService->calculateEndSemesterGrades($selectedKelas, $selectedMapel);
            
            $assessments = Assessment::with(['learningObjectives', 'scores'])
                ->where('id_kelas', $selectedKelas)
                ->where('id_mapel', $selectedMapel)
                ->get();

            $babs = Bab::with('rencanaPenilaians')->where('id_mapel', $selectedMapel)->orderBy('urutan')->get();
            
            $tps = LearningObjective::where(function ($q) use ($selectedMapel) {
                $q->where('id_mapel', $selectedMapel)
                    ->orWhereHas('cp', fn ($cq) => $cq->where('id_mapel', $selectedMapel))
                    ->orWhereHas('atp', fn ($aq) => $aq->where('id_mapel', $selectedMapel));
            })->get();
        }

        $reportCards = [];
        $classSubjectId = null;
        if ($selectedKelas && $selectedMapel) {
            $csIds = \App\Models\ClassSubject::where('id_kelas', $selectedKelas)
                ->where('id_mapel', $selectedMapel)
                ->orderBy('id_class_subject')
                ->pluck('id_class_subject');
            $classSubjectId = $csIds->first();
            if ($csIds->isNotEmpty()) {
                $reportCards = \App\Models\ReportCard::whereIn('id_class_subject', $csIds)
                    ->get()
                    ->keyBy('id_siswa');
            }
        }

        $setting = \App\Models\AppSetting::current();
        $today = now()->toDateString();
        $buildTimeline = function ($start, $end, $label) use ($today) {
            if (!$start && !$end) {
                return ['start' => null, 'end' => null, 'is_within' => true, 'warning' => null];
            }
            $s = $start ? \Carbon\Carbon::parse($start)->toDateString() : null;
            $e = $end ? \Carbon\Carbon::parse($end)->toDateString() : null;
            $within = (!$s || $today >= $s) && (!$e || $today <= $e);
            $warning = $within
                ? null
                : "Peringatan: Saat ini di luar jadwal pengisian nilai {$label} (" . ($s ?? '...') . " s.d. " . ($e ?? '...') . "). Anda tetap dapat menyimpan nilai.";
            return ['start' => $s, 'end' => $e, 'is_within' => $within, 'warning' => $warning];
        };

        $officialGrades = ($selectedKelas && $selectedMapel)
            ? $gradingService->calculateOfficialMidAndFinal((int) $selectedKelas, (int) $selectedMapel)
            : [];

        $cpTpService = app(\App\Services\CpTpLearningService::class);
        $cpClaims = ($selectedKelas && $selectedMapel)
            ? $cpTpService->getClassMapelCpClaims((int) $selectedKelas, (int) $selectedMapel)
            : [];
        $isMultiTeacher = ($selectedKelas && $selectedMapel)
            ? $cpTpService->isMultiTeacherClassSubject((int) $selectedKelas, (int) $selectedMapel)
            : false;

        return Inertia::render('Guru/NilaiAkhir', [
            'kelasList' => $kelasList,
            'mapelList' => $mapelList,
            'allocationsByMapel' => $allocationsMap,
            'selectedKelas' => $selectedKelas,
            'selectedMapel' => $selectedMapel,
            'midSemesterData' => $midSemesterData,
            'endSemesterData' => $endSemesterData,
            'officialGrades' => $officialGrades,
            'ptsTimeline' => $buildTimeline($setting->pts_input_start ?? null, $setting->pts_input_end ?? null, 'PTS'),
            'pasTimeline' => $buildTimeline($setting->pas_input_start ?? null, $setting->pas_input_end ?? null, 'PAS'),
            'kkm' => $kkm,
            'assessments' => $assessments,
            'babs' => $babs,
            'tps' => $tps,
            'classSubjectId' => $classSubjectId,
            'reportCards' => $reportCards,
            'cpClaims' => $cpClaims,
            'currentTeacherId' => (int) $user->id_guru,
            'isMultiTeacher' => $isMultiTeacher,
        ]);
    }

    /**
     * Guru Mapel meninjau draf nilai & deskripsi capaian kompetensi positif lalu menyimpan DRAFT / mengajukan DITINJAU.
     */
    public function simpanRaporMapel(Request $request)
    {
        $validated = $request->validate([
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'submit_action' => 'required|in:DRAFT,DITINJAU',
            'records' => 'required|array|min:1',
            'records.*.id_siswa' => 'required|integer|exists:students,id_siswa',
            'records.*.deskripsi_capaian' => 'required|string|max:1500',
        ]);

        $user = Auth::user();
        $matchingClassSubjects = \App\Models\ClassSubject::where('id_kelas', $validated['id_kelas'])
            ->where('id_mapel', $validated['id_mapel'])
            ->orderBy('id_class_subject')
            ->get();

        if ($matchingClassSubjects->isEmpty()) {
            abort(404, 'Alokasi kelas dan mata pelajaran tidak ditemukan.');
        }

        $cs = $matchingClassSubjects->first();
        $csIds = $matchingClassSubjects->pluck('id_class_subject');

        $teaches = $matchingClassSubjects->contains(fn ($row) => (int) $row->id_guru_mutlak === (int) $user->id_guru)
            || \App\Models\Timetable::whereIn('id_class_subject', $csIds)->where('id_guru', $user->id_guru)->exists();

        if (!$teaches) {
            abort(403, 'Anda tidak mengampu kelas dan mata pelajaran ini.');
        }

        $lockedExists = \App\Models\ReportCard::whereIn('id_class_subject', $csIds)
            ->where('status_approval', 'DIKUNCI')
            ->exists();

        if ($lockedExists) {
            return back()->with('error', 'Rapor kelas & mata pelajaran ini sudah DIKUNCI. Hubungi Admin Kurikulum untuk pembukaan kunci disertai alasan.');
        }

        $setting = \App\Models\AppSetting::current();
        $gradingService = new GradingService();
        $endData = $gradingService->calculateEndSemesterGrades($validated['id_kelas'], $validated['id_mapel']);
        $studentsEndMap = collect($endData['students'])->keyBy('id_siswa');
        $policyVer = $endData['config']->policy_version ?? '2026.1-KM';

        // Cegah pengajuan finalisasi DITINJAU bila masih ada siswa yang nilainya belum lengkap (Sementara)
        if ($validated['submit_action'] === 'DITINJAU') {
            $anyIncomplete = collect($endData['students'])->contains(fn ($s) => empty($s['is_final']) || $s['nilai_rapor'] === null);
            if ($anyIncomplete) {
                return back()->with('error', 'Belum dapat diajukan finalisasi karena masih terdapat bukti penilaian wajib TP yang belum lengkap (berstatus Sementara). Simpan sebagai Draf terlebih dahulu.');
            }
        }

        foreach ($validated['records'] as $rec) {
            $sid = (int) $rec['id_siswa'];
            $calc = $studentsEndMap->get($sid);

            \App\Models\ReportCard::updateOrCreate(
                [
                    'id_siswa' => $sid,
                    'id_class_subject' => $cs->id_class_subject,
                ],
                [
                    'academic_year' => $setting->academic_year ?? '2026/2027',
                    'semester' => $setting->active_semester ?? 'GANJIL',
                    'nilai_rata_tp' => $calc['rata_tp'] ?? null,
                    'nilai_sas' => $calc['sas'] !== null ? (int) round($calc['sas']) : 0,
                    'nilai_akhir' => $calc['nilai_rapor'] !== null ? (int) $calc['nilai_rapor'] : 0,
                    'deskripsi_capaian' => $rec['deskripsi_capaian'],
                    'status_kelengkapan' => !empty($calc['is_final']) ? 'LENGKAP' : 'SEMENTARA',
                    'status_approval' => $validated['submit_action'],
                    'policy_version' => $policyVer,
                ]
            );
        }

        $msg = $validated['submit_action'] === 'DITINJAU'
            ? 'Rapor berhasil diajukan untuk ditinjau & disahkan oleh Kurikulum.'
            : 'Draf deskripsi & nilai rapor berhasil disimpan.';

        return back()->with('success', $msg);
    }

    public function simpanNilaiAkhir(Request $request)
    {
        $request->validate([
            'id_kelas' => 'required|exists:classes,id_kelas',
            'id_mapel' => 'required|exists:subjects,id_mapel',
            'tipe' => 'required|in:STS,SAS',
            'students' => 'required|array',
            'students.*.id_siswa' => 'required|exists:students,id_siswa',
            'students.*.nilai' => 'nullable|numeric|min:0|max:100',
        ]);

        $user = Auth::user();
        $idKelas = $request->id_kelas;
        $idMapel = $request->id_mapel;
        $tipe = $request->tipe;

        // Cari atau buat Bab pertama (sebagai fallback jika bab belum ada)
        // Karena Asesmen membutuhkan id_bab
        $bab = Bab::where('id_mapel', $idMapel)->orderBy('urutan')->first();
        if (!$bab) {
            $bab = Bab::create([
                'id_mapel' => $idMapel,
                'nama_bab' => 'Pendahuluan / Asesmen Utama',
                'urutan' => 1,
                'semester' => 'GANJIL',
            ]);
        }

        // Cari atau buat Asesmen STS/SAS
        $assessment = Assessment::where([
            'id_kelas' => $idKelas,
            'id_mapel' => $idMapel,
            'kategori' => 'SUMATIF',
            'bentuk_asesmen' => $tipe,
        ])->first();

        if (!$assessment) {
            $assessment = Assessment::create([
                'id_bab' => $bab->id_bab,
                'id_kelas' => $idKelas,
                'id_mapel' => $idMapel,
                'id_guru' => $user->id_guru,
                'nama_asesmen' => 'Sumatif ' . ($tipe === 'STS' ? 'Tengah' : 'Akhir') . ' Semester (' . $tipe . ')',
                'kategori' => 'SUMATIF',
                'bentuk_asesmen' => $tipe,
                'tanggal' => now()->toDateString(),
                'status' => 'SELESAI',
                'semester' => $bab->semester,
            ]);
        } else {
            $assessment->status = 'SELESAI';
            $assessment->save();
        }

        foreach ($request->students as $studentData) {
            if ($studentData['nilai'] === null || $studentData['nilai'] === '') {
                StudentAssessmentScore::where('id_assessment', $assessment->id_assessment)
                    ->where('id_siswa', $studentData['id_siswa'])
                    ->delete();
            } else {
                StudentAssessmentScore::updateOrCreate(
                    [
                        'id_assessment' => $assessment->id_assessment,
                        'id_siswa' => $studentData['id_siswa'],
                    ],
                    [
                        'nilai' => $studentData['nilai'],
                    ]
                );
            }
        }

        return redirect()->back()->with('message', 'Nilai ' . $tipe . ' berhasil disimpan.');
    }

    public function importNilaiExcel(Request $request, TeacherExcelGradeImportService $importService)
    {
        $validated = $request->validate([
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'judul_penilaian' => 'nullable|string|max:180',
            'tp_ids' => 'nullable|array',
            'tp_ids.*' => 'integer|exists:learning_objectives,id_tp',
            'rows' => 'required|array|min:1',
            'rows.*.id_siswa' => 'nullable|integer',
            'rows.*.nis' => 'nullable|string|max:50',
            'rows.*.tp_scores' => 'nullable|array',
            'rows.*.sts' => 'nullable',
            'rows.*.sas' => 'nullable',
        ]);

        $summary = $importService->importForClassSubject(Auth::user(), $validated);

        $parts = [];
        if ($summary['tp_scores_saved'] > 0) {
            $parts[] = "{$summary['tp_scores_saved']} nilai pada {$summary['tp_updated_count']} TP";
        }
        if ($summary['sts_scores_saved'] > 0) {
            $parts[] = "{$summary['sts_scores_saved']} nilai STS";
        }
        if ($summary['sas_scores_saved'] > 0) {
            $parts[] = "{$summary['sas_scores_saved']} nilai SAS";
        }

        $detail = empty($parts) ? 'Data nilai' : implode(', ', $parts);

        return redirect()->back()->with('message', "Upload Excel berhasil: {$detail} tersimpan ke LMS & Rapor.");
    }

    public function raporPreview()
    {
        return redirect()->route('guru.nilai-akhir', ['tab' => 'akhir']);
    }

    /**
     * Mode Sederhana: Buka Kelas On-Demand
     * - Hanya Guru Utama (id_guru_mutlak) yang boleh membuka
     * - Selalu tanggal hari ini & otomatis jumlah_jp = durasi_jp alokasi mapel kelas
     * - Maksimal 1 sesi per (Kelas + Mapel) per hari
     * - Langsung AKTIF & terhitung mengajar (selfie opsional)
     */
    public function bukaKelasSimple(Request $request)
    {
        $request->validate([
            'id_class_subject' => 'required|exists:class_subjects,id_class_subject',
        ]);

        $user = Auth::user();
        $cs = \App\Models\ClassSubject::with(['clas', 'subject'])
            ->where('id_class_subject', $request->id_class_subject)
            ->where('id_guru_mutlak', $user->id_guru)
            ->first();

        if (!$cs) {
            abort(403, 'Akses ditolak. Hanya Guru Utama yang ditugaskan pada kelas & mata pelajaran ini yang dapat membuka sesi.');
        }

        $today = now()->toDateString();

        $existing = \App\Models\KbmSession::where('tanggal', $today)
            ->where('id_kelas', $cs->id_kelas)
            ->where('id_mapel', $cs->id_mapel)
            ->where(function ($q) use ($user) {
                $q->where('id_guru_aktual', $user->id_guru)
                  ->orWhere('id_guru_terjadwal', $user->id_guru);
            })
            ->whereNotIn('status_sesi', ['KOSONG'])
            ->first();

        if ($existing) {
            if ((int) $existing->id_guru_aktual === (int) $user->id_guru && $existing->status_sesi === 'AKTIF') {
                return redirect()->route('guru.sesi-kbm', $existing->id);
            }
            return redirect()->back()->with('error', 'Maksimal 1 sesi per guru pada kelas & mata pelajaran ini per hari.');
        }

        $session = \Illuminate\Support\Facades\DB::transaction(function () use ($cs, $user, $today) {
            $newSession = \App\Models\KbmSession::create([
                'tanggal' => $today,
                'id_timetable' => null,
                'id_kelas' => $cs->id_kelas,
                'id_mapel' => $cs->id_mapel,
                'jam_ke' => null,
                'jumlah_jp' => $cs->durasi_jp ?? 1,
                'mode_sesi' => 'SIMPLE',
                'id_guru_terjadwal' => $user->id_guru,
                'id_guru_aktual' => $user->id_guru,
                'status_sesi' => 'AKTIF',
                'status_guru' => 'HADIR',
                'waktu_scan_masuk' => now(),
            ]);

            $dailyMap = \App\Models\StudentDailyAttendance::where('id_kelas', $cs->id_kelas)
                ->where('tanggal', $today)
                ->get()
                ->keyBy('id_siswa');

            $studentsInClass = \App\Models\Student::where('id_kelas', $cs->id_kelas)->get();
            foreach ($studentsInClass as $s) {
                $initialStatus = $dailyMap->has($s->id_siswa) ? $dailyMap->get($s->id_siswa)->status : 'HADIR';
                \App\Models\StudentAttendance::updateOrCreate(
                    [
                        'id_kbm_session' => $newSession->id,
                        'id_siswa' => $s->id_siswa,
                    ],
                    [
                        'status' => $initialStatus,
                        'metode' => 'SYSTEM',
                        'waktu_presensi' => null,
                    ]
                );
            }

            return $newSession;
        });

        return redirect()->route('guru.sesi-kbm', $session->id)->with('success', "Kelas {$cs->clas?->nama_kelas} ({$cs->subject?->nama_mapel} • {$session->jumlah_jp} JP) berhasil dibuka!");
    }

    public function mulaiKbm($id_sesi)
    {
        $session = \App\Models\KbmSession::findOrFail($id_sesi);
        
        $blockSessions = \App\Models\KbmSession::where('tanggal', $session->tanggal)
            ->where('id_kelas', $session->id_kelas)
            ->where('id_mapel', $session->id_mapel)
            ->where('id_guru_terjadwal', $session->id_guru_terjadwal)
            ->get();

        $requireQr = \App\Models\AppSetting::current()->require_student_qr_validation !== false;

        foreach ($blockSessions as $bSession) {
            if ($bSession->status_sesi === 'PENDING') {
                if ($requireQr) {
                    $bSession->status_sesi = 'SCANNING';
                    $bSession->status_guru = 'PENDING';
                    $bSession->waktu_scan_masuk = null;
                    $bSession->save();
                } else {
                    $bSession->status_sesi = 'AKTIF';
                    $bSession->status_guru = 'HADIR';
                    $bSession->waktu_scan_masuk = now();
                    $bSession->save();
                }
            }
        }

        return redirect()->route('guru.sesi-kbm', $id_sesi)->with('message', 'Sesi KBM berhasil dimulai.');
    }

    public function uploadSelfieKbm(Request $request, $id_sesi)
    {
        $request->validate([
            'foto' => 'required|string',
            'latitude' => 'nullable|string',
            'longitude' => 'nullable|string',
        ]);

        $session = \App\Models\KbmSession::findOrFail($id_sesi);

        // Decode base64 image
        $image = $request->input('foto');
        $image = str_replace('data:image/jpeg;base64,', '', $image);
        $image = str_replace(' ', '+', $image);
        $imageName = 'selfie_' . $id_sesi . '_' . time() . '.jpg';

        $dirPath = public_path('uploads/selfie');
        if (!file_exists($dirPath)) {
            mkdir($dirPath, 0755, true);
        }

        file_put_contents($dirPath . '/' . $imageName, base64_decode($image));
        $filePath = '/uploads/selfie/' . $imageName;

        // Cari semua sesi dalam blok yang sama (atau hanya sesi ini pada Mode Sederhana)
        $blockSessions = ($session->mode_sesi === 'SIMPLE' || $session->id_timetable === null)
            ? collect([$session])
            : \App\Models\KbmSession::where('tanggal', $session->tanggal)
                ->where('id_kelas', $session->id_kelas)
                ->where('id_mapel', $session->id_mapel)
                ->where('id_guru_terjadwal', $session->id_guru_terjadwal)
                ->get();

        foreach ($blockSessions as $bSession) {
            $wasAlreadyActive = $bSession->status_sesi === 'AKTIF';
            $bSession->status_sesi = 'AKTIF';
            $bSession->status_guru = 'HADIR';
            if (!$bSession->waktu_scan_masuk) {
                $bSession->waktu_scan_masuk = now();
            }
            $bSession->foto_selfie = $filePath;
            $bSession->latitude = $request->input('latitude');
            $bSession->longitude = $request->input('longitude');
            $bSession->save();

            // Inisialisasi absensi semua siswa hanya jika belum aktif sebelumnya (mewarisi Absen Harian)
            if (!$wasAlreadyActive) {
                $bDateStr = $bSession->tanggal instanceof \Carbon\Carbon
                    ? $bSession->tanggal->toDateString()
                    : substr((string) $bSession->tanggal, 0, 10);
                $dailyMap = \App\Models\StudentDailyAttendance::where('id_kelas', $bSession->id_kelas)
                    ->where('tanggal', $bDateStr)
                    ->get()
                    ->keyBy('id_siswa');

                $studentsInClass = \App\Models\Student::where('id_kelas', $bSession->id_kelas)->get();
                foreach ($studentsInClass as $s) {
                    $initialStatus = $dailyMap->has($s->id_siswa) ? $dailyMap->get($s->id_siswa)->status : 'HADIR';
                    \App\Models\StudentAttendance::updateOrCreate(
                        [
                            'id_kbm_session' => $bSession->id,
                            'id_siswa' => $s->id_siswa,
                        ],
                        [
                            'status' => $initialStatus,
                            'metode' => 'SYSTEM',
                            'waktu_presensi' => null,
                        ]
                    );
                }
            }
        }

        return redirect()->route('guru.sesi-kbm', $id_sesi)->with('message', 'Foto dokumentasi selfie berhasil disimpan.');
    }

    public function selesaiKbm($id_sesi)
    {
        $session = \App\Models\KbmSession::findOrFail($id_sesi);
        
        $blockSessions = ($session->mode_sesi === 'SIMPLE' || $session->id_timetable === null)
            ? collect([$session])
            : \App\Models\KbmSession::where('tanggal', $session->tanggal)
                ->where('id_kelas', $session->id_kelas)
                ->where('id_mapel', $session->id_mapel)
                ->where('id_guru_terjadwal', $session->id_guru_terjadwal)
                ->get();

        foreach ($blockSessions as $bSession) {
            $bSession->status_sesi = 'SELESAI';
            $bSession->status_guru = 'HADIR';
            $bSession->waktu_scan_keluar = now();
            $bSession->save();
        }

        return redirect()->route('guru.dashboard')->with('message', 'Sesi KBM selesai.');
    }

    public function simpanPresensi(Request $request, $id_sesi)
    {
        $request->validate([
            'students' => 'required|array',
            'materi_log' => 'nullable|string|max:255',
            'id_cp' => 'nullable|integer|exists:curriculum_cps,id_cp',
            'id_tp' => 'nullable|integer|exists:learning_objectives,id_tp',
            'id_cp_material' => 'nullable|integer|exists:cp_materials,id_cp_material',
            'id_tugas_fokus' => 'nullable|integer|exists:assignments,id_tugas',
            'publish_fokus_tugas' => 'nullable|boolean',
        ]);

        $session = \App\Models\KbmSession::with(['subject', 'guruAktual', 'clas'])->findOrFail($id_sesi);
        if ($request->filled('id_cp') && Auth::user()?->id_guru) {
            app(\App\Services\CpTpLearningService::class)->ensureTeacherCanUseCpInClass(
                (int) $request->id_cp,
                (int) $session->id_kelas,
                (int) Auth::user()->id_guru
            );
        }
        if ($request->filled('id_tp') && (int) $session->id_tp !== (int) $request->id_tp) {
            $tpTarget = \App\Models\LearningObjective::find((int) $request->id_tp);
            if ($tpTarget) {
                $gate = app(\App\Services\CpTpLearningService::class)->checkTeacherCanAdvanceToTp($tpTarget, (int) $session->id_kelas);
                if (!$gate['unlocked']) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'id_tp' => $gate['reason'],
                    ]);
                }
            }
        }
        $sessionDateStr = $session->tanggal instanceof \Carbon\Carbon
            ? $session->tanggal->toDateString()
            : substr((string) $session->tanggal, 0, 10);
        
        $blockSessions = ($session->mode_sesi === 'SIMPLE' || $session->id_timetable === null)
            ? collect([$session])
            : \App\Models\KbmSession::where('tanggal', $sessionDateStr)
                ->where('id_kelas', $session->id_kelas)
                ->where('id_mapel', $session->id_mapel)
                ->where('id_guru_terjadwal', $session->id_guru_terjadwal)
                ->get();

        // Data acuan deteksi bolos: Absen Harian hari itu & Sesi-sesi sebelumnya yang sudah berjalan hari itu
        $dailyMap = \App\Models\StudentDailyAttendance::where('id_kelas', $session->id_kelas)
            ->where('tanggal', $sessionDateStr)
            ->get()
            ->keyBy('id_siswa');

        $blockIds = $blockSessions->pluck('id')->all();
        $earlierSessions = \App\Models\KbmSession::with(['subject', 'attendances'])
            ->where('tanggal', $sessionDateStr)
            ->where('id_kelas', $session->id_kelas)
            ->whereNotIn('id', $blockIds)
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->where(function ($q) use ($session) {
                if ($session->jam_ke !== null) {
                    $q->where('jam_ke', '<', $session->jam_ke)->orWhere('id', '<', $session->id);
                } else {
                    $q->where('id', '<', $session->id);
                }
            })
            ->orderBy('id')
            ->get();

        $anomaliesDetected = 0;
        $autoFilledDailyCount = 0;
        $primarySessionId = $blockSessions->first()->id;

        foreach ($blockSessions as $bSession) {
            $dirtySession = false;
            if ($request->has('materi_log')) {
                $bSession->materi_log = $request->materi_log;
                $dirtySession = true;
            }
            foreach (['id_cp', 'id_tp', 'id_cp_material', 'id_tugas_fokus'] as $fkField) {
                if ($request->has($fkField)) {
                    $bSession->{$fkField} = $request->input($fkField) ?: null;
                    $dirtySession = true;
                }
            }
            if ($dirtySession) {
                $bSession->save();
            }

            if ($bSession->id === $primarySessionId && $request->filled('id_tugas_fokus')) {
                $fokusTask = \App\Models\Assignment::where('id_kelas', $session->id_kelas)
                    ->where('id_mapel', $session->id_mapel)
                    ->find($request->input('id_tugas_fokus'));
                if ($fokusTask) {
                    $updates = ['id_kbm_session' => $primarySessionId];
                    if ($request->boolean('publish_fokus_tugas') && $fokusTask->status === 'DRAFT') {
                        $updates['status'] = 'AKTIF';
                    }
                    $fokusTask->update($updates);
                }
            }

            foreach ($request->students as $studentData) {
                $idSiswa = (int) $studentData['id'];
                $st = $studentData['status'];

                \App\Models\StudentAttendance::updateOrCreate(
                    [
                        'id_kbm_session' => $bSession->id,
                        'id_siswa' => $idSiswa,
                    ],
                    [
                        'status' => $st,
                        'metode' => 'MANUAL_GURU',
                        'waktu_presensi' => $st === 'HADIR' ? now() : null,
                    ]
                );

                // Deteksi anomali BOLOS_SESI hanya pada sesi utama blok ini agar tidak duplikat per JP dalam 1 blok
                if ($bSession->id === $primarySessionId) {
                    if ($st === 'ALPA') {
                        $dailyRec = $dailyMap->get($idSiswa);
                        $wasDailyHadir = $dailyRec && $dailyRec->status === 'HADIR';

                        $hadirEarlierMapel = null;
                        foreach ($earlierSessions as $es) {
                            $attEs = $es->attendances->firstWhere('id_siswa', $idSiswa);
                            if ($attEs && $attEs->status === 'HADIR') {
                                $hadirEarlierMapel = $es->subject?->nama_mapel ?? 'Sesi Sebelumnya';
                                break;
                            }
                        }

                        if ($wasDailyHadir || $hadirEarlierMapel !== null) {
                            $prevEvidence = [];
                            if ($wasDailyHadir) {
                                $prevEvidence[] = $dailyRec->is_terlambat ? 'Absen Harian: HADIR (Terlambat)' : 'Absen Harian: HADIR';
                            }
                            if ($hadirEarlierMapel) {
                                $prevEvidence[] = "Sesi Sebelumnya ({$hadirEarlierMapel}): HADIR";
                            }
                            $prevText = implode(', ', $prevEvidence);
                            $mapelNow = $session->subject?->nama_mapel ?? 'Sesi Ini';
                            $guruNow = $session->guruAktual?->nama_guru ?? Auth::user()?->name ?? 'Guru';

                            \App\Models\AttendanceAnomaly::updateOrCreate(
                                [
                                    'id_kbm_session' => $primarySessionId,
                                    'id_siswa' => $idSiswa,
                                ],
                                [
                                    'tanggal' => $sessionDateStr,
                                    'id_kelas' => $session->id_kelas,
                                    'id_mapel' => $session->id_mapel,
                                    'id_guru' => $session->id_guru_aktual ?? Auth::user()?->id_guru,
                                    'jenis_anomali' => 'BOLOS_SESI',
                                    'status_sebelumnya' => substr($prevText, 0, 185),
                                    'deskripsi' => "Tercatat {$prevText}, namun ALFA tanpa keterangan pada sesi {$mapelNow} ({$guruNow}).",
                                    'is_resolved' => false,
                                ]
                            );
                            $anomaliesDetected++;
                        } else {
                            // Memang Alfa dari pagi & tidak pernah hadir di sesi sebelumnya -> bukan bolos tengah hari
                            \App\Models\AttendanceAnomaly::where('id_kbm_session', $primarySessionId)
                                ->where('id_siswa', $idSiswa)
                                ->delete();
                        }
                    } else {
                        // Jika status HADIR, SAKIT, atau IZIN (misal pulang sakit resmi), bersihkan anomali bolos pada sesi ini
                        \App\Models\AttendanceAnomaly::where('id_kbm_session', $primarySessionId)
                            ->where('id_siswa', $idSiswa)
                            ->delete();
                    }

                    // Auto-Fill Absensi Harian jika kelas/siswa belum memiliki catatan absensi harian pada tanggal sesi ini
                    // (Tidak pernah menimpa catatan yang sudah diisi Petugas Kelas, Wali Kelas, atau Terlambat dari Piket)
                    if (!$dailyMap->has($idSiswa)) {
                        $createdDaily = \App\Models\StudentDailyAttendance::create([
                            'id_siswa' => $idSiswa,
                            'id_kelas' => $session->id_kelas,
                            'tanggal' => $sessionDateStr,
                            'status' => $st,
                            'is_terlambat' => false,
                            'keterangan' => null,
                            'recorded_by_role' => 'GURU',
                            'recorded_by_user_id' => Auth::id(),
                            'is_locked_walas' => false,
                        ]);
                        $dailyMap->put($idSiswa, $createdDaily);
                        $autoFilledDailyCount++;
                    }
                }
            }
        }

        $autoFillNote = $autoFilledDailyCount > 0
            ? " (Absensi harian kelas otomatis terisi untuk {$autoFilledDailyCount} siswa yang belum tercatat hari ini)."
            : '';

        $msg = $anomaliesDetected > 0
            ? "Presensi & Jurnal disimpan. 🚨 Terdeteksi {$anomaliesDetected} siswa yang sebelumnya HADIR hari ini namun ALFA di sesi ini (notifikasi terkirim ke Wali Kelas, Piket & Admin).{$autoFillNote}"
            : "Presensi dan Jurnal berhasil disimpan.{$autoFillNote}";

        return redirect()->back()->with('message', $msg);
    }

    public function riwayatJurnal()
    {
        $user = Auth::user();
        
        // Ambil semua sesi yang diampu guru ini dan sudah SELESAI
        $sessions = \App\Models\KbmSession::with(['clas', 'subject', 'attendances'])
            ->where(function($q) use ($user) {
                $q->where('id_guru_terjadwal', $user->id_guru)
                  ->orWhere('id_guru_aktual', $user->id_guru);
            })
            ->where('status_sesi', 'SELESAI')
            ->orderBy('tanggal', 'desc')
            ->orderBy('jam_ke', 'desc')
            ->get()
            ->map(function ($session) {
                $totalSiswa = \App\Models\Student::where('id_kelas', $session->id_kelas)->count();
                $hadir = $session->attendances->where('status', 'HADIR')->count();
                $sakit = $session->attendances->where('status', 'SAKIT')->count();
                $izin = $session->attendances->where('status', 'IZIN')->count();
                $alpa = $session->attendances->where('status', 'ALPA')->count();

                return [
                    'id' => $session->id,
                    'tanggal' => $session->tanggal->format('Y-m-d'),
                    'kelas' => $session->clas->nama_kelas ?? 'Unknown',
                    'mapel' => $session->subject->nama_mapel ?? 'Unknown',
                    'jam_ke' => $session->jam_ke,
                    'materi_log' => $session->materi_log ?? '-',
                    'stats' => [
                        'total' => $totalSiswa,
                        'hadir' => $hadir,
                        'sakit' => $sakit,
                        'izin' => $izin,
                        'alpa' => $alpa,
                    ]
                ];
            });

        return Inertia::render('Guru/RiwayatJurnal', [
            'sessions' => $sessions,
        ]);
    }

    public function jadwal()
    {
        $user = Auth::user();
        
        $timetable = Timetable::with(['classSubject.clas', 'classSubject.subject'])
            ->where('id_guru', $user->id_guru)
            ->get();

        $jpSchedules = \App\Models\JpSchedule::orderBy('shift')
            ->orderByRaw("FIELD(hari, 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU')")
            ->orderBy('waktu_mulai')
            ->get()
            ->groupBy(['shift', 'hari']);

        return Inertia::render('Guru/Jadwal', [
            'timetable' => $timetable,
            'jpSchedules' => $jpSchedules
        ]);
    }
}
