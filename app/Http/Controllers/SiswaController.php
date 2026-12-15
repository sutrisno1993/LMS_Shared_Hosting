<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;

use App\Models\Student;
use App\Models\Timetable;

class SiswaController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        $today = now()->toDateString();
        
        // Ambil data siswa
        $siswa = Student::with('clas')->find($user->id_siswa);

        $jadwalRaw = [];
        if ($siswa && $siswa->id_kelas) {
            $jadwalRaw = \App\Models\KbmSession::with(['clas', 'subject', 'guruAktual'])
                ->where('id_kelas', $siswa->id_kelas)
                ->where('tanggal', $today)
                ->orderBy('jam_ke')
                ->get();
        }

        // Get day of week name
        $dayOfWeek = now()->dayOfWeek;
        $days = ['MINGGU', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];
        $hariEnum = $days[$dayOfWeek];
        
        $shift = $siswa->clas->shift_operasional ?? 'PAGI';
        $operationMode = \App\Models\AppSetting::current()->operation_mode ?? 'PRO';

        if ($operationMode === 'SIMPLE') {
            // Mode Sederhana: Tampilkan sesi kelas yang dibuka / berjalan hari ini tanpa bergantung JpSchedule
            $formattedJadwal = collect($jadwalRaw)
                ->whereNotIn('status_sesi', ['KOSONG'])
                ->map(function ($session) use ($user) {
                    $attendance = \App\Models\StudentAttendance::where('id_kbm_session', $session->id)
                        ->where('id_siswa', $user->id_siswa)
                        ->first();

                    $jamMulai = $session->waktu_scan_masuk ? $session->waktu_scan_masuk->format('H:i') : 'Hari Ini';
                    $jamSelesai = $session->waktu_scan_keluar ? $session->waktu_scan_keluar->format('H:i') : 'Aktif';

                    return [
                        'id' => $session->id,
                        'mapel' => $session->subject->nama_mapel ?? 'Unknown',
                        'guru' => $session->guruAktual->nama_guru ?? 'Unknown',
                        'jamKe' => ($session->jumlah_jp ?? 1),
                        'jamMulai' => $jamMulai,
                        'jamSelesai' => $jamSelesai,
                        'status' => $session->status_sesi,
                        'isTimeActive' => $session->status_sesi === 'AKTIF',
                        'isTimePassed' => $session->status_sesi === 'SELESAI',
                        'presensiSiswa' => $attendance ? $attendance->status : null,
                        'ruang' => 'Kelas ' . ($session->clas->nama_kelas ?? ''),
                    ];
                })
                ->values();
        } else {
            // Retrieve JpSchedules for today and this shift
            $schedules = \App\Models\JpSchedule::where('hari', $hariEnum)
                ->where('shift', $shift)
                ->orderBy('waktu_mulai')
                ->get();

            $formattedJadwal = $schedules->map(function ($jp) use ($jadwalRaw, $user) {
                $session = collect($jadwalRaw)->firstWhere('jam_ke', $jp->jam_ke);
                
                $jamMulai = substr($jp->waktu_mulai, 0, 5);
                $jamSelesai = substr($jp->waktu_selesai, 0, 5);

                // Cek apakah JP ini adalah jam pelajaran aktif saat ini
                $nowTime = now()->toTimeString();
                $isTimeActive = ($nowTime >= $jp->waktu_mulai && $nowTime <= $jp->waktu_selesai);
                $isTimePassed = ($nowTime > $jp->waktu_selesai);

                if (!$jp->is_kbm) {
                    // Jam Istirahat
                    return [
                        'id' => 'break-' . $jp->id,
                        'mapel' => '☕ ISTIRAHAT',
                        'guru' => 'Istirahat Sejenak',
                        'jamKe' => 0,
                        'jamMulai' => $jamMulai,
                        'jamSelesai' => $jamSelesai,
                        'status' => 'BREAK',
                        'isTimeActive' => $isTimeActive,
                        'isTimePassed' => $isTimePassed,
                        'presensiSiswa' => null,
                        'ruang' => '-',
                    ];
                }

                if ($session) {
                    $attendance = \App\Models\StudentAttendance::where('id_kbm_session', $session->id)
                        ->where('id_siswa', $user->id_siswa)
                        ->first();

                    return [
                        'id' => $session->id,
                        'mapel' => $session->subject->nama_mapel ?? 'Unknown',
                        'guru' => $session->guruAktual->nama_guru ?? 'Unknown',
                        'jamKe' => $session->jam_ke,
                        'jamMulai' => $jamMulai,
                        'jamSelesai' => $jamSelesai,
                        'status' => $session->status_sesi,
                        'isTimeActive' => $isTimeActive,
                        'isTimePassed' => $isTimePassed,
                        'presensiSiswa' => $attendance ? $attendance->status : null,
                        'ruang' => 'Ruang Kelas',
                    ];
                }

                // Jika kosong/tidak ada kelas di jam ke tersebut
                return [
                    'id' => 'empty-' . $jp->id,
                    'mapel' => 'Tidak Ada Kelas',
                    'guru' => '-',
                    'jamKe' => $jp->jam_ke,
                    'jamMulai' => $jamMulai,
                    'jamSelesai' => $jamSelesai,
                    'status' => 'KOSONG',
                    'isTimeActive' => $isTimeActive,
                    'isTimePassed' => $isTimePassed,
                    'presensiSiswa' => null,
                    'ruang' => '-',
                ];
            })->values();
        }

        // Cek apakah ada Ujian Live aktif untuk sesi kelas hari ini
        $activeLiveExam = null;
        $activeSession = collect($jadwalRaw)->firstWhere('status_sesi', 'AKTIF');
        if (!$activeSession && $siswa && $siswa->id_kelas) {
            // Fallback: Cari sesi aktif kelas ini tanpa membatasi tanggal hari ini (berguna saat simulasi/mock time)
            $activeSession = \App\Models\KbmSession::where('id_kelas', $siswa->id_kelas)
                ->where('status_sesi', 'AKTIF')
                ->first();
        }
        if ($activeSession) {
            $activeLiveExam = \App\Models\LiveExam::with('questionBank')
                ->where('id_kbm_session', $activeSession->id)
                ->where('status', 'ACTIVE')
                ->first();
        }

        // Cek tugas aktif untuk siswa ini
        $activeAssignments = collect();
        if ($siswa && $siswa->id_kelas) {
            $cpTpService = app(\App\Services\CpTpLearningService::class);
            $activeAssignments = \App\Models\Assignment::with([
                'subject',
                'teacher',
                'tp:id_tp,kode_tp',
                'submissions' => fn ($q) => $q->where('id_siswa', $siswa->id_siswa),
            ])
                ->where('id_kelas', $siswa->id_kelas)
                ->where('status', 'AKTIF')
                ->where(function ($q) {
                    $q->where('has_deadline', false)
                        ->orWhere('allow_late_submit', true)
                        ->orWhere('deadline', '>=', now());
                })
                ->orderByDesc('updated_at')
                ->limit(10)
                ->get()
                ->map(function ($a) use ($siswa, $cpTpService) {
                    $sub = $a->submissions->first();
                    $prereq = $cpTpService->checkPrerequisite($a, (int) $siswa->id_siswa, (int) $siswa->id_kelas);
                    $hasDeadline = $a->has_deadline !== false;
                    $isOverdue = $hasDeadline && $a->deadline && now()->gt($a->deadline);

                    return [
                        'id_tugas' => $a->id_tugas,
                        'judul' => $a->judul,
                        'tipe' => $a->tipe,
                        'jenis_kegiatan' => $a->jenis_kegiatan ?? 'TUGAS',
                        'fungsi_asesmen' => $a->fungsi_asesmen ?? 'SUMATIF',
                        'deadline_mode' => $a->deadline_mode ?? ($hasDeadline ? 'TANGGAL' : 'TANPA_BATAS'),
                        'has_deadline' => $hasDeadline,
                        'allow_late_submit' => $a->allow_late_submit !== false,
                        'deadline' => $a->deadline?->toIso8601String(),
                        'deadline_display' => $hasDeadline && $a->deadline ? $a->deadline->format('d M Y H:i') : null,
                        'is_overdue' => $isOverdue,
                        'is_locked' => !$prereq['unlocked'],
                        'lock_reason' => $prereq['reason'],
                        'tp_kode' => $a->tp?->kode_tp,
                        'urutan_tp' => $a->urutan_tp,
                        'my_status' => $sub?->status,
                        'my_nilai' => $sub?->nilai,
                        'subject' => $a->subject,
                        'teacher' => $a->teacher,
                    ];
                })
                ->values();
        }

        return Inertia::render('Siswa/Dashboard', [
            'siswa' => $siswa,
            'kelas' => $siswa->clas->nama_kelas ?? 'Unknown',
            'jadwal' => $formattedJadwal,
            'activeLiveExam' => $activeLiveExam ? [
                'id_exam' => $activeLiveExam->id_exam,
                'judul' => $activeLiveExam->questionBank->judul ?? 'Asesmen Live',
                'tujuan' => $activeLiveExam->tujuan,
                'durasi' => $activeLiveExam->durasi,
            ] : null,
            'activeAssignments' => $activeAssignments,
        ]);
    }

    public function scanQr()
    {
        $user = Auth::user();
        $siswa = Student::find($user->id_siswa);
        
        $activeSession = null;
        if ($siswa && $siswa->id_kelas) {
            $activeSession = \App\Models\KbmSession::with('subject')
                ->where('id_kelas', $siswa->id_kelas)
                ->where('status_sesi', 'SCANNING')
                ->first();
        }

        return Inertia::render('Siswa/ScanQR', [
            'activeSession' => $activeSession ? [
                'id_kbm_session' => $activeSession->id,
                'mapel' => $activeSession->subject->nama_mapel ?? 'Mata Pelajaran',
            ] : null,
        ]);
    }

    public function processScan(Request $request)
    {
        $request->validate([
            'payload' => 'required|string'
        ]);

        try {
            $data = json_decode($request->payload, true);
            if (!isset($data['id_kbm_session']) || !isset($data['timestamp'])) {
                return response()->json(['message' => 'QR Code tidak valid!'], 400);
            }

            // Validasi Kedaluwarsa (15 detik, di-bypass jika local environment atau mode simulasi aktif)
            $diffSeconds = (time() * 1000 - $data['timestamp']) / 1000;
            $isMockTime = app()->environment(['local', 'development']) && \Illuminate\Support\Facades\Cache::has('time_offset');
            if (!app()->environment(['local', 'development']) && !$isMockTime && ($diffSeconds > 15 || $diffSeconds < -15)) {
                return response()->json(['message' => 'QR Code sudah KEDALUWARSA! Silakan scan QR terbaru di layar proyektor.'], 400);
            }

            $session = \App\Models\KbmSession::find($data['id_kbm_session']);
            if (!$session) {
                return response()->json(['message' => 'Sesi KBM tidak ditemukan!'], 404);
            }

            // Validasi Kelas Siswa
            $user = Auth::user();
            $siswa = Student::find($user->id_siswa);
            if ($siswa->id_kelas !== $session->id_kelas) {
                return response()->json(['message' => 'DITOLAK! Anda men-scan jadwal dari kelas lain.'], 403);
            }
            // Validasi Status Sesi
            if ($session->status_sesi !== 'SCANNING') {
                return response()->json(['message' => 'Sesi KBM ini belum dimulai oleh Guru atau sudah selesai.'], 400);
            }

            // Cari semua sesi dalam blok yang sama
            $blockSessions = \App\Models\KbmSession::where('tanggal', $session->tanggal)
                ->where('id_kelas', $session->id_kelas)
                ->where('id_mapel', $session->id_mapel)
                ->where('id_guru_terjadwal', $session->id_guru_terjadwal)
                ->get();

            foreach ($blockSessions as $bSession) {
                if ($bSession->status_sesi === 'SCANNING' || $bSession->status_sesi === 'PENDING') {
                    $bSession->status_sesi = 'AKTIF';
                    $bSession->status_guru = 'HADIR';
                    $bSession->waktu_scan_masuk = now();
                    $bSession->save();
                }

                // Inisialisasi absensi semua siswa di kelas ini sebagai default HADIR (SYSTEM)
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
            return response()->json([
                'message' => 'Berhasil! Kelas ' . ($session->subject->nama_mapel ?? '') . ' resmi dimulai.',
            ]);

        } catch (\Exception $e) {
            return response()->json(['message' => 'Terjadi kesalahan sistem.'], 500);
        }
    }

    public function ujianLive()
    {
        return Inertia::render('Siswa/UjianLive');
    }

    public function getLiveExam()
    {
        $user = Auth::user();
        $siswa = Student::find($user->id_siswa);
        $today = now()->toDateString();

        // Cari sesi KBM siswa hari ini yang sedang AKTIF
        $activeSession = \App\Models\KbmSession::where('id_kelas', $siswa->id_kelas)
            ->where('status_sesi', 'AKTIF')
            ->orderBy('tanggal', 'desc')
            ->first();

        if (!$activeSession) {
            return response()->json(['exam' => null, 'message' => 'Tidak ada sesi kelas yang aktif.']);
        }

        // Cari Ujian yang dilaunching ke sesi ini
        $exam = \App\Models\LiveExam::with(['questionBank.questions' => function($q) {
            // Sembunyikan jawaban_benar saat dikirim ke frontend siswa!
            $q->select(
                'id_question', 'id_bank', 'pertanyaan',
                'gambar_pertanyaan',
                'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'opsi_e',
                'gambar_opsi_a', 'gambar_opsi_b', 'gambar_opsi_c', 'gambar_opsi_d', 'gambar_opsi_e'
            );
        }])
        ->where('id_kbm_session', $activeSession->id)
        ->where('status', 'ACTIVE')
        ->first();

        if (!$exam) {
            return response()->json(['exam' => null, 'message' => 'Tidak ada asesmen aktif saat ini.']);
        }

        // ======= LOGIKA ACAK + LIMIT SOAL PER SISWA =======
        $allQuestions = $exam->questionBank->questions->values()->toArray();

        if ($exam->acak_soal) {
            // Gunakan seed deterministik: kombinasi id_exam + id_siswa sehingga per siswa unik
            // tapi tetap konsisten jika siswa refresh
            $seed = crc32($exam->id_exam . '_' . $siswa->id_siswa);
            // Buat array indeks acak menggunakan seed
            $indices = range(0, count($allQuestions) - 1);
            srand($seed);
            shuffle($indices);
            srand(); // Reset seed

            $shuffled = [];
            foreach ($indices as $i) {
                $shuffled[] = $allQuestions[$i];
            }
            $allQuestions = $shuffled;
        }

        // Batasi jumlah soal jika limit_soal di-set
        if ($exam->limit_soal && $exam->limit_soal < count($allQuestions)) {
            $allQuestions = array_slice($allQuestions, 0, $exam->limit_soal);
        }

        // ======= HITUNG SISA WAKTU =======
        $secondsElapsed  = $exam->started_at ? now()->diffInSeconds($exam->started_at) : 0;
        $secondsRemaining = max(0, ($exam->durasi * 60) - $secondsElapsed);

        // Ambil jawaban siswa yang sudah tersimpan (jika mereka me-refresh halaman)
        $answered = \App\Models\StudentAnswer::where('id_exam', $exam->id_exam)
            ->where('id_siswa', $siswa->id_siswa)
            ->get();

        // Bangun response exam dengan questions yang sudah diacak/dibatasi
        $examData = $exam->toArray();
        $examData['question_bank']['questions'] = $allQuestions;

        return response()->json([
            'exam'              => $examData,
            'answered'          => $answered->pluck('jawaban_siswa', 'id_question'),
            'seconds_remaining' => $secondsRemaining,
        ]);
    }

    public function submitAnswer(Request $request)
    {
        $request->validate([
            'id_exam' => 'required|exists:live_exams,id_exam',
            'id_question' => 'required|exists:questions,id_question',
            'jawaban_siswa' => 'required|in:A,B,C,D,E'
        ]);

        $user = Auth::user();
        $exam = \App\Models\LiveExam::find($request->id_exam);

        if ($exam->status !== 'ACTIVE') {
            return response()->json(['message' => 'Ujian sudah ditutup oleh Guru!'], 400);
        }

        $question = \App\Models\Question::find($request->id_question);
        $isCorrect = ($question->jawaban_benar === $request->jawaban_siswa);

        \App\Models\StudentAnswer::updateOrCreate(
            [
                'id_exam' => $request->id_exam,
                'id_siswa' => $user->id_siswa,
                'id_question' => $request->id_question,
            ],
            [
                'jawaban_siswa' => $request->jawaban_siswa,
                'is_correct' => $isCorrect
            ]
        );

        return response()->json(['message' => 'Jawaban tersimpan']);
    }

    public function nilai()
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->find($user->id_siswa);

        $defaultKkm = \App\Models\AppSetting::current()->default_kkm ?? 75;
        $midConfig = \App\Models\SchoolGradingConfig::where('tipe_rapor', 'TENGAH_SEMESTER')->where('is_active', true)->first();
        $endConfig = \App\Models\SchoolGradingConfig::where('tipe_rapor', 'AKHIR_SEMESTER')->where('is_active', true)->first();

        $nilaiList = [];

        if ($siswa && $siswa->id_kelas) {
            $classSubjects = \App\Models\ClassSubject::with(['subject', 'guruMutlak'])
                ->where('id_kelas', $siswa->id_kelas)
                ->get()
                ->filter(fn ($cs) => $cs->subject !== null)
                ->groupBy('id_mapel');

            $gradingService = new \App\Services\GradingService();

            foreach ($classSubjects as $idMapel => $group) {
                $cs = $group->first();
                $guruNames = $group->map(fn ($row) => $row->guruMutlak?->nama_guru)
                    ->filter()
                    ->unique()
                    ->values();

                if ($guruNames->isEmpty()) {
                    $timetableEntry = \App\Models\Timetable::with('teacher')
                        ->whereIn('id_class_subject', $group->pluck('id_class_subject'))
                        ->whereNotNull('id_guru')
                        ->first();
                    if ($timetableEntry?->teacher) {
                        $guruNames->push($timetableEntry->teacher->nama_guru);
                    }
                }

                $guruDisplay = $guruNames->isNotEmpty() ? $guruNames->implode(', ') : 'Unknown';
                $mapelKkm = (int) ($cs->subject->kkm ?? $defaultKkm);

                // Hitung nilai akhir semester via GradingService
                $endGrades = $gradingService->calculateEndSemesterGrades($siswa->id_kelas, $idMapel);
                $studentEndGrade = collect($endGrades['students'])->firstWhere('id_siswa', $siswa->id_siswa);

                // Hitung nilai tengah semester via GradingService
                $midGrades = $gradingService->calculateMidSemesterGrades($siswa->id_kelas, $idMapel);
                $studentMidGrade = collect($midGrades['students'])->firstWhere('id_siswa', $siswa->id_siswa);

                // TP progress breakdown
                $tpProgressData = $gradingService->calculateStudentTpProgress($siswa->id_siswa, $idMapel);
                $tpProgressList = $tpProgressData['tps'] ?? [];

                // Rincian Tugas & Penilaian per Mapel (Tugas 1, Tugas 2, Ulangan, dll.)
                $assignments = \App\Models\Assignment::with([
                    'tp:id_tp,kode_tp,deskripsi_tp,batas_kktp',
                    'slot:id_slot,urutan,jenis_kegiatan',
                ])
                    ->where('id_kelas', $siswa->id_kelas)
                    ->where('id_mapel', $idMapel)
                    ->where('status', '<>', 'DRAFT')
                    ->orderBy('urutan_tp')
                    ->orderBy('id_tugas')
                    ->get();

                $submissionsByTask = $assignments->isNotEmpty()
                    ? \App\Models\AssignmentSubmission::where('id_siswa', $siswa->id_siswa)
                        ->whereIn('id_tugas', $assignments->pluck('id_tugas'))
                        ->get()
                        ->keyBy('id_tugas')
                    : collect();

                $emptyCount = 0;
                $belowKkmCount = 0;
                $waitingGradeCount = 0;

                $tasksDetail = $assignments->map(function ($task) use ($submissionsByTask, $mapelKkm, &$emptyCount, &$belowKkmCount, &$waitingGradeCount) {
                    $sub = $submissionsByTask->get($task->id_tugas);
                    $kktp = (int) ($task->tp?->batas_kktp ?? $mapelKkm);
                    $isSubmitted = $sub && ($sub->first_submitted_at !== null || $sub->submitted_at !== null || $sub->nilai !== null);
                    $nilai = ($sub && $sub->nilai !== null) ? (float) $sub->nilai : null;

                    if (!$isSubmitted) {
                        $statusKey = 'KOSONG';
                        $statusLabel = 'Belum Dikerjakan / Kosong';
                        $emptyCount++;
                    } elseif ($sub->status !== 'DINILAI' && $nilai === null) {
                        $statusKey = 'MENUNGGU_NILAI';
                        $statusLabel = 'Menunggu Koreksi Guru';
                        $waitingGradeCount++;
                    } elseif ($nilai !== null && $nilai < $kktp) {
                        $statusKey = 'DIBAWAH_KKM';
                        $statusLabel = 'Di Bawah KKM (Perlu Remedial)';
                        $belowKkmCount++;
                    } else {
                        $statusKey = 'TUNTAS';
                        $statusLabel = 'Tuntas';
                    }

                    return [
                        'id_tugas' => (int) $task->id_tugas,
                        'judul' => $task->judul,
                        'kode_tp' => $task->tp?->kode_tp ?? 'Lintas TP',
                        'deskripsi_tp' => $task->tp?->deskripsi_tp,
                        'jenis_kegiatan' => $task->jenis_kegiatan ?? $task->slot?->jenis_kegiatan ?? 'TUGAS',
                        'fungsi_asesmen' => $task->fungsi_asesmen ?? 'SUMATIF',
                        'kktp' => $kktp,
                        'nilai' => $nilai !== null ? (int) round($nilai) : null,
                        'status_key' => $statusKey,
                        'status_label' => $statusLabel,
                        'catatan_guru' => $sub?->catatan_guru,
                        'deadline_display' => $task->deadline ? $task->deadline->format('d M Y H:i') : 'Tanpa Batas',
                    ];
                })->values();

                // Cek juga jika nilai STS atau SAS yang sudah diisi ternyata di bawah KKM
                if ($studentMidGrade && $studentMidGrade['sts'] !== null && (float) $studentMidGrade['sts'] < $mapelKkm) {
                    $belowKkmCount++;
                }
                if ($studentEndGrade && $studentEndGrade['sas'] !== null && (float) $studentEndGrade['sas'] < $mapelKkm) {
                    $belowKkmCount++;
                }

                // Generate deskripsi capaian dinamis berbahasa positif
                $desc = $tpProgressData['deskripsi_draft'] ?? '';
                if (!$desc && count($tpProgressList) > 0) {
                    $sortedTps = collect($tpProgressList)->filter(fn ($t) => $t['nilai'] !== null)->sortByDesc('nilai');
                    if ($sortedTps->count() > 0) {
                        $highest = $sortedTps->first();
                        $lowest = $sortedTps->last();
                        $desc = "Menunjukkan penguasaan yang baik dalam " . $highest['deskripsi_tp'] . ".";
                        if ($highest['id_tp'] !== $lowest['id_tp']) {
                            $desc .= " Perlu penguatan lebih lanjut pada " . $lowest['deskripsi_tp'] . ".";
                        }
                    }
                }

                $nilaiList[] = [
                    'id' => $cs->id_class_subject,
                    'id_mapel' => (int) $idMapel,
                    'nama' => $cs->subject->nama_resmi_rapor ?: ($cs->subject->nama_mapel ?? 'Unknown'),
                    'guru' => $guruDisplay,
                    'kkm' => $mapelKkm,
                    'empty_count' => $emptyCount,
                    'below_kkm_count' => $belowKkmCount,
                    'waiting_grade_count' => $waitingGradeCount,
                    'has_warning' => ($emptyCount > 0 || $belowKkmCount > 0),
                    'tasks' => $tasksDetail,
                    'mid' => [
                        'absensi' => $studentMidGrade ? $studentMidGrade['absensi'] : 100,
                        'formatif' => $studentMidGrade ? $studentMidGrade['formatif'] : null,
                        'sts' => $studentMidGrade ? $studentMidGrade['sts'] : null,
                        'nilai_rapor' => $studentMidGrade ? $studentMidGrade['nilai_rapor'] : null,
                    ],
                    'end' => [
                        'absensi' => $studentEndGrade ? ($studentEndGrade['absensi'] ?? 100) : 100,
                        'formatif' => $studentEndGrade ? $studentEndGrade['formatif'] : null,
                        'sts' => $studentEndGrade ? $studentEndGrade['sts'] : null,
                        'sas' => $studentEndGrade ? $studentEndGrade['sas'] : null,
                        'nilai_rapor' => $studentEndGrade ? $studentEndGrade['nilai_rapor'] : null,
                    ],
                    'deskripsi' => $desc ?: 'Belum ada deskripsi capaian.',
                    'details' => $tpProgressList,
                    'expanded' => false
                ];
            }
        }

        return Inertia::render('Siswa/Nilai', [
            'nilaiList' => $nilaiList,
            'midConfig' => $midConfig,
            'endConfig' => $endConfig,
        ]);
    }

    public function kuesioner()
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->find($user->id_siswa);

        // Cari kuesioner yang sedang AKTIF
        $activeQuestionnaire = \App\Models\Questionnaire::with('questions')
            ->where('is_active', true)
            ->first();

        $targets = [];

        if ($activeQuestionnaire) {
            if ($activeQuestionnaire->tipe === 'WALI_KELAS') {
                if ($siswa->clas && $siswa->clas->id_guru_wali) {
                    $wali = \App\Models\Teacher::find($siswa->clas->id_guru_wali);
                    if ($wali) {
                        $targets[] = $wali;
                    }
                }
            } else if ($activeQuestionnaire->tipe === 'GURU_MAPEL') {
                // Ambil seluruh guru yang mengajar di kelas siswa ini (dari ClassSubject & Timetable)
                $csIds = \App\Models\ClassSubject::where('id_kelas', $siswa->id_kelas)->pluck('id_class_subject');
                $guruMutlakIds = \App\Models\ClassSubject::where('id_kelas', $siswa->id_kelas)
                    ->whereNotNull('id_guru_mutlak')
                    ->pluck('id_guru_mutlak');
                $timetableGuruIds = \App\Models\Timetable::whereIn('id_class_subject', $csIds)
                    ->whereNotNull('id_guru')
                    ->pluck('id_guru');

                $guruIds = $guruMutlakIds->merge($timetableGuruIds)->unique()->filter();

                $targets = \App\Models\Teacher::whereIn('id_guru', $guruIds)
                    ->where(function ($sub) {
                        $sub->where('is_struktural', false)
                            ->orWhereNull('struktural_level')
                            ->orWhere('struktural_level', '!=', 1);
                    })
                    ->orderBy('nama_guru')
                    ->get();
            }
            
            // Ambil id_guru yang sudah dinilai oleh siswa ini untuk kuesioner yang sedang aktif
            $answeredGuruIds = \App\Models\QuestionnaireResponse::where('id_questionnaire', $activeQuestionnaire->id_questionnaire)
                ->where('id_siswa', $siswa->id_siswa)
                ->where('respondent_type', 'SISWA')
                ->pluck('id_guru_target')
                ->unique()
                ->toArray();
                
            // Saring target, tandai mana yang sudah dikerjakan
            $targets = collect($targets)->map(function($guru) use ($answeredGuruIds) {
                $guru->sudah_dinilai = in_array($guru->id_guru, $answeredGuruIds);
                return $guru;
            });
        }

        return Inertia::render('Siswa/Kuesioner', [
            'questionnaire' => $activeQuestionnaire,
            'targets' => $targets
        ]);
    }

    public function submitKuesioner(Request $request)
    {
        $request->validate([
            'id_questionnaire' => 'required|exists:questionnaires,id_questionnaire',
            'id_guru_target' => 'required|exists:teachers,id_guru',
            'responses' => 'required|array', // key: id_q_question, value: rating_score
            'komentar' => 'nullable|string'
        ]);

        $user = Auth::user();

        // Cek apakah kuesioner masih aktif
        $q = \App\Models\Questionnaire::find($request->id_questionnaire);
        if (!$q->is_active) {
            return redirect()->back()->with('error', 'Kuesioner ini sudah ditutup.');
        }

        foreach ($request->responses as $id_q_question => $rating) {
            \App\Models\QuestionnaireResponse::updateOrCreate(
                [
                    'id_questionnaire' => $request->id_questionnaire,
                    'id_siswa' => $user->id_siswa,
                    'id_guru_target' => $request->id_guru_target,
                    'id_q_question' => $id_q_question,
                    'respondent_type' => 'SISWA',
                ],
                [
                    'rating_score' => $rating,
                    'komentar' => $request->komentar // simpan komentar di semua response untuk guru ini (atau salah satu saja juga boleh)
                ]
            );
        }

        return redirect()->back()->with('success', 'Terima kasih atas penilaian Anda!');
    }

    public function jadwal()
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->find($user->id_siswa);

        $timetable = [];
        $jpSchedules = [];

        if ($siswa && $siswa->id_kelas) {
            $timetable = Timetable::with(['classSubject.subject', 'teacher'])
                ->whereHas('classSubject', function ($query) use ($siswa) {
                    $query->where('id_kelas', $siswa->id_kelas);
                })
                ->get();

            $shift = $siswa->clas->shift_operasional ?? 'PAGI';

            $jpSchedules = \App\Models\JpSchedule::where('shift', $shift)
                ->orderByRaw("FIELD(hari, 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU')")
                ->orderBy('waktu_mulai')
                ->get()
                ->groupBy('hari');
        }

        return Inertia::render('Siswa/Jadwal', [
            'timetable' => $timetable,
            'jpSchedules' => $jpSchedules,
            'kelas' => $siswa->clas->nama_kelas ?? 'Unknown',
            'shift' => $siswa->clas->shift_operasional ?? 'PAGI',
        ]);
    }

    /**
     * Halaman Input Absensi Harian Kelas (Khusus 1-2 Siswa yang Ditunjuk Wali Kelas)
     */
    public function absenHarianIndex(Request $request)
    {
        $user = Auth::user();
        $siswa = Student::with('clas.waliKelas')->find($user->id_siswa);

        if (!$siswa || !$siswa->is_petugas_absen) {
            abort(403, 'Akses ditolak. Hanya siswa yang ditunjuk Wali Kelas sebagai Petugas Absen Kelas yang dapat mengakses halaman ini.');
        }

        $today = now()->toDateString();
        $allowBackfill = (bool) ($siswa->clas?->allow_student_backfill_attendance ?? false);
        $requestedTanggal = $request->input('tanggal', $today);

        // Hanya izinkan pilih tanggal lalu jika Wali Kelas sedang membuka akses backfill dan tanggal <= hari ini
        if (
            $allowBackfill
            && is_string($requestedTanggal)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedTanggal)
            && $requestedTanggal <= $today
        ) {
            $tanggal = $requestedTanggal;
        } else {
            $tanggal = $today;
        }

        $isToday = ($tanggal === $today);

        $classmates = Student::where('id_kelas', $siswa->id_kelas)
            ->orderBy('nama_siswa')
            ->get();

        $dailyMap = \App\Models\StudentDailyAttendance::where('id_kelas', $siswa->id_kelas)
            ->where('tanggal', $tanggal)
            ->get()
            ->keyBy('id_siswa');

        $students = $classmates->map(function ($s) use ($dailyMap) {
            $rec = $dailyMap->get($s->id_siswa);
            $lockedByPiket = $rec && $rec->is_terlambat;
            $lockedByWalas = $rec && $rec->is_locked_walas;

            return [
                'id_siswa' => $s->id_siswa,
                'nis' => $s->nis,
                'nama_siswa' => $s->nama_siswa,
                'status' => $rec ? $rec->status : 'HADIR',
                'is_terlambat' => $rec ? (bool) $rec->is_terlambat : false,
                'waktu_datang' => $rec?->waktu_datang,
                'keterangan' => $rec?->keterangan ?? '',
                'recorded_by_role' => $rec?->recorded_by_role,
                'is_locked' => $lockedByWalas || $lockedByPiket,
                'lock_reason' => $lockedByPiket
                    ? 'Dicatat Terlambat oleh Petugas Piket (' . substr($rec->waktu_datang ?? '', 0, 5) . ')'
                    : ($lockedByWalas ? 'Sudah dikoreksi oleh Wali Kelas' : null),
            ];
        })->values();

        $dailyLink = \App\Models\ClassDailyLink::getOrCreateForDate((int) $siswa->id_kelas, $tanggal, $user->id);

        $missedPastDates = $allowBackfill
            ? app(\App\Services\MissedAttendanceAuditService::class)->getMissedPastDatesForClass((int) $siswa->id_kelas, 30)
            : [];

        return Inertia::render('Siswa/AbsenHarian', [
            'kelas' => $siswa->clas?->nama_kelas ?? '-',
            'waliKelas' => $siswa->clas?->waliKelas?->nama_guru ?? '-',
            'tanggal' => $tanggal,
            'todayDate' => $today,
            'isToday' => $isToday,
            'allowBackfill' => $allowBackfill,
            'missedPastDates' => $missedPastDates,
            'students' => $students,
            'alreadySubmitted' => $dailyMap->isNotEmpty(),
            'dailyLink' => [
                'share_token' => $dailyLink->share_token,
                'share_url' => url('/pantau-kelas/' . $dailyLink->share_token),
                'foto_kegiatan_pagi' => $dailyLink->foto_kegiatan_pagi ?? [],
                'catatan_pagi' => $dailyLink->catatan_pagi ?? '',
                'is_active' => (bool) $dailyLink->is_active,
            ],
        ]);
    }

    /**
     * Petugas Absen Kelas menyimpan Absensi Harian (Hanya S / I / A; default HADIR)
     * - Hari ini: WAJIB sudah mengunggah minimal 1 foto selfie kelas.
     * - Tanggal lampau: hanya diizinkan saat Wali Kelas membuka akses absensi kelewat.
     */
    public function simpanAbsenHarian(Request $request)
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->find($user->id_siswa);

        if (!$siswa || !$siswa->is_petugas_absen) {
            abort(403, 'Akses ditolak. Anda bukan Petugas Absen Kelas.');
        }

        $validated = $request->validate([
            'tanggal' => 'nullable|date',
            'records' => 'required|array',
            'records.*.id_siswa' => 'required|integer|exists:students,id_siswa',
            'records.*.status' => 'required|in:HADIR,SAKIT,IZIN,ALPA',
            'records.*.keterangan' => 'nullable|string|max:255',
        ]);

        $today = now()->toDateString();
        $tanggal = !empty($validated['tanggal'])
            ? \Carbon\Carbon::parse($validated['tanggal'])->toDateString()
            : $today;

        if ($tanggal > $today) {
            return redirect()->back()->with('error', 'Tidak dapat mengisi absensi untuk tanggal yang akan datang.');
        }

        $isToday = ($tanggal === $today);

        if (!$isToday && !(bool) ($siswa->clas?->allow_student_backfill_attendance ?? false)) {
            abort(403, 'Akses pengisian absensi tanggal sebelumnya sedang ditutup oleh Wali Kelas.');
        }

        // Wajib foto selfie bersama teman sekelas untuk pengisian absensi hari ini
        if ($isToday) {
            $dailyLink = \App\Models\ClassDailyLink::where('id_kelas', $siswa->id_kelas)
                ->where('tanggal', $today)
                ->first();
            $photos = is_array($dailyLink?->foto_kegiatan_pagi) ? $dailyLink->foto_kegiatan_pagi : [];
            if (count($photos) === 0) {
                return redirect()->back()->with('error', 'Wajib mengunggah minimal 1 foto selfie bersama teman sekelas terlebih dahulu sebelum menyimpan absensi hari ini.');
            }
        }

        $validStudentIds = Student::where('id_kelas', $siswa->id_kelas)->pluck('id_siswa')->flip();

        \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $siswa, $tanggal, $isToday, $validStudentIds, $user) {
            $activeSessionIds = $isToday
                ? \App\Models\KbmSession::where('tanggal', $tanggal)
                    ->where('id_kelas', $siswa->id_kelas)
                    ->where('status_sesi', 'AKTIF')
                    ->pluck('id')
                : collect();

            foreach ($validated['records'] as $row) {
                $idSiswa = (int) $row['id_siswa'];
                if (!$validStudentIds->has($idSiswa)) {
                    continue;
                }

                $existing = \App\Models\StudentDailyAttendance::where('id_siswa', $idSiswa)
                    ->where('tanggal', $tanggal)
                    ->first();

                // Jangan timpa koreksi Wali Kelas atau status Terlambat dari Petugas Piket
                if ($existing && ($existing->is_locked_walas || $existing->is_terlambat)) {
                    continue;
                }

                $newStatus = $row['status'];

                \App\Models\StudentDailyAttendance::updateOrCreate(
                    ['id_siswa' => $idSiswa, 'tanggal' => $tanggal],
                    [
                        'id_kelas' => $siswa->id_kelas,
                        'status' => $newStatus,
                        'is_terlambat' => false,
                        'keterangan' => $newStatus === 'HADIR' ? null : ($row['keterangan'] ?? null),
                        'recorded_by_role' => 'PETUGAS_SISWA',
                        'recorded_by_user_id' => $user->id,
                        'is_locked_walas' => false,
                    ]
                );

                if ($activeSessionIds->isNotEmpty()) {
                    \App\Models\StudentAttendance::whereIn('id_kbm_session', $activeSessionIds)
                        ->where('id_siswa', $idSiswa)
                        ->where('metode', 'SYSTEM')
                        ->update(['status' => $newStatus]);
                }
            }
        });

        $msg = $isToday
            ? 'Absensi harian kelas hari ini berhasil disimpan! Silakan bagikan laporan ke grup WhatsApp Wali Murid.'
            : "Absensi harian susulan untuk tanggal {$tanggal} berhasil disimpan!";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Petugas Absen Kelas mengunggah foto kegiatan pagi siswa di kelas + catatan singkat
     */
    public function uploadFotoPagiKelas(Request $request)
    {
        $user = Auth::user();
        $siswa = Student::find($user->id_siswa);

        if (!$siswa || !$siswa->is_petugas_absen) {
            abort(403, 'Akses ditolak. Anda bukan Petugas Absen Kelas.');
        }

        $request->validate([
            'catatan_pagi' => 'nullable|string|max:255',
            'foto' => 'nullable|image|max:5120',
            'foto_base64' => 'nullable|string',
        ]);

        $today = now()->toDateString();
        $link = \App\Models\ClassDailyLink::getOrCreateForDate((int) $siswa->id_kelas, $today, $user->id);
        $photos = is_array($link->foto_kegiatan_pagi) ? $link->foto_kegiatan_pagi : [];

        $newPhotoPath = $this->saveClassActivityPhoto($request, (int) $siswa->id_kelas, $today);
        if ($newPhotoPath) {
            if (count($photos) >= 3) {
                $removed = array_shift($photos);
                if ($removed && file_exists(public_path(ltrim($removed, '/')))) {
                    @unlink(public_path(ltrim($removed, '/')));
                }
            }
            $photos[] = $newPhotoPath;
        }

        $link->update([
            'foto_kegiatan_pagi' => array_values($photos),
            'catatan_pagi' => $request->filled('catatan_pagi') ? $request->catatan_pagi : $link->catatan_pagi,
        ]);

        return redirect()->back()->with('success', 'Foto & keterangan kegiatan kelas pagi ini berhasil diperbarui!');
    }

    public function hapusFotoPagiKelas(Request $request)
    {
        $user = Auth::user();
        $siswa = Student::find($user->id_siswa);

        if (!$siswa || !$siswa->is_petugas_absen) {
            abort(403, 'Akses ditolak.');
        }

        $request->validate(['photo_path' => 'required|string']);

        $today = now()->toDateString();
        $link = \App\Models\ClassDailyLink::getOrCreateForDate((int) $siswa->id_kelas, $today, $user->id);
        $photos = collect($link->foto_kegiatan_pagi ?? [])
            ->reject(fn ($p) => $p === $request->photo_path)
            ->values()
            ->all();

        if (str_starts_with($request->photo_path, '/uploads/kegiatan_kelas/') && file_exists(public_path(ltrim($request->photo_path, '/')))) {
            @unlink(public_path(ltrim($request->photo_path, '/')));
        }

        $link->update(['foto_kegiatan_pagi' => $photos]);

        return redirect()->back()->with('success', 'Foto kegiatan kelas berhasil dihapus.');
    }

    private function saveClassActivityPhoto(Request $request, int $idKelas, string $tanggal): ?string
    {
        $dir = public_path('uploads/kegiatan_kelas');
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        if ($request->hasFile('foto')) {
            $file = $request->file('foto');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $name = "pagi_{$idKelas}_{$tanggal}_" . uniqid() . ".{$ext}";
            $file->move($dir, $name);
            return '/uploads/kegiatan_kelas/' . $name;
        }

        if ($request->filled('foto_base64')) {
            $raw = $request->input('foto_base64');
            if (preg_match('/^data:image\/(\w+);base64,/', $raw, $m)) {
                $ext = strtolower($m[1]) === 'png' ? 'png' : 'jpg';
                $raw = substr($raw, strpos($raw, ',') + 1);
            } else {
                $ext = 'jpg';
            }
            $decoded = base64_decode(str_replace(' ', '+', $raw));
            if ($decoded !== false) {
                $name = "pagi_{$idKelas}_{$tanggal}_" . uniqid() . ".{$ext}";
                file_put_contents($dir . '/' . $name, $decoded);
                return '/uploads/kegiatan_kelas/' . $name;
            }
        }

        return null;
    }
}
