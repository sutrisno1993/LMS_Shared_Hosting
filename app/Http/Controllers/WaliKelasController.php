<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;

class WaliKelasController extends Controller
{
    public function dashboard()
    {
        $user = Auth::user();
        
        // Cari kelas perwalian guru
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first();

        if (!$kelas) {
            return Inertia::render('WaliKelas/Dashboard', [
                'kelas' => null,
                'students' => [],
                'subjects' => [],
            ]);
        }

        // Ambil mata pelajaran di kelas ini beserta gurunya
        $classSubjects = \App\Models\ClassSubject::with(['subject'])
            ->where('id_kelas', $kelas->id_kelas)
            ->get();

        $subjects = $classSubjects->map(fn($cs) => [
            'id_mapel' => $cs->id_mapel,
            'nama_mapel' => $cs->subject->nama_mapel ?? 'Unknown',
            'id_class_subject' => $cs->id_class_subject,
        ]);

        $studentsRaw = \App\Models\Student::where('id_kelas', $kelas->id_kelas)
            ->orderBy('nama_siswa')
            ->get();

        // Ambil data nilai akhir (ReportCard)
        $reportCards = \App\Models\ReportCard::whereIn('id_siswa', $studentsRaw->pluck('id_siswa'))
            ->whereIn('id_class_subject', $classSubjects->pluck('id_class_subject'))
            ->get()
            ->groupBy('id_siswa');

        // Ambil data absensi harian & absensi sesi untuk rekap persentase kehadiran
        $dailyAttendances = \App\Models\StudentDailyAttendance::whereIn('id_siswa', $studentsRaw->pluck('id_siswa'))
            ->get()
            ->groupBy('id_siswa');
        $attendances = \App\Models\StudentAttendance::whereIn('id_siswa', $studentsRaw->pluck('id_siswa'))
            ->get()
            ->groupBy('id_siswa');

        $studentsData = $studentsRaw->map(function($siswa) use ($reportCards, $attendances, $dailyAttendances, $classSubjects) {
            $studentDaily = $dailyAttendances->get($siswa->id_siswa) ?? collect();
            if ($studentDaily->count() > 0) {
                $hadir = $studentDaily->where('status', 'HADIR')->count();
                $totalAtt = $studentDaily->count();
                $kehadiran = round(($hadir / $totalAtt) * 100);
            } else {
                $studentAtts = $attendances->get($siswa->id_siswa) ?? collect();
                $hadir = $studentAtts->where('status', 'HADIR')->count();
                $totalAtt = $studentAtts->count();
                $kehadiran = $totalAtt > 0 ? round(($hadir / $totalAtt) * 100) : 100;
            }

            // Map nilai per mapel
            $grades = [];
            $totalRapor = 0;
            $countedMapels = 0;

            $studentRCs = $reportCards->get($siswa->id_siswa) ?? collect();

            foreach ($classSubjects as $cs) {
                $rc = $studentRCs->firstWhere('id_class_subject', $cs->id_class_subject);
                $nilai_akhir = $rc ? $rc->nilai_akhir : null;
                $nilai_sas = $rc ? $rc->nilai_sas : null;

                $grades[$cs->id_mapel] = [
                    'nilai_sas' => $nilai_sas,
                    'nilai_akhir' => $nilai_akhir,
                ];

                if ($nilai_akhir !== null) {
                    $totalRapor += $nilai_akhir;
                    $countedMapels++;
                }
            }

            $raporPct = $classSubjects->count() > 0 ? round(($countedMapels / $classSubjects->count()) * 100) : 0;
            $rataRapor = $countedMapels > 0 ? round($totalRapor / $countedMapels, 1) : null;

            return [
                'id' => $siswa->id_siswa,
                'nama' => $siswa->nama_siswa,
                'nis' => $siswa->nis,
                'kehadiran' => $kehadiran,
                'poin' => 0, // Mocked / Default
                'raporPct' => $raporPct,
                'grades' => $grades,
                'rataRapor' => $rataRapor,
            ];
        });

        $unresolvedAnomalies = \App\Models\AttendanceAnomaly::with(['student', 'subject', 'teacher'])
            ->where('id_kelas', $kelas->id_kelas)
            ->where('is_resolved', false)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'tanggal' => $a->tanggal?->format('Y-m-d'),
                'nama_siswa' => $a->student?->nama_siswa ?? '-',
                'mapel' => $a->subject?->nama_mapel ?? '-',
                'guru' => $a->teacher?->nama_guru ?? '-',
                'deskripsi' => $a->deskripsi,
            ]);

        $petugasAbsenList = $studentsRaw->where('is_petugas_absen', true)->pluck('nama_siswa')->values();

        return Inertia::render('WaliKelas/Dashboard', [
            'kelas' => $kelas,
            'students' => $studentsData,
            'subjects' => $subjects,
            'unresolvedAnomalies' => $unresolvedAnomalies,
            'petugasAbsenList' => $petugasAbsenList,
        ]);
    }

    public function p5Assessment()
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first();

        $students = [];
        if ($kelas) {
            $students = \App\Models\Student::where('id_kelas', $kelas->id_kelas)
                ->orderBy('nama_siswa')
                ->get()
                ->map(fn($s) => [
                    'id' => $s->id_siswa,
                    'nama' => $s->nama_siswa,
                    'nilai' => 'BSH',
                    'catatan' => '',
                ]);
        }

        return Inertia::render('WaliKelas/P5Assessment', [
            'kelas' => $kelas,
            'students' => $students,
        ]);
    }

    public function jurnalIndex(Request $request)
    {
        $user = Auth::user();
        
        // Cari kelas yang dibimbing oleh guru ini
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first();
        
        if (!$kelas) {
            return Inertia::render('WaliKelas/Jurnal', [
                'sessions' => [],
                'kelas' => null,
                'teacherStats' => [],
                'filters' => []
            ]);
        }

        $semester = $request->input('semester', 'GANJIL'); // GANJIL = Jul-Des, GENAP = Jan-Jun
        $year = $request->input('year', date('Y'));
        $id_mapel = $request->input('id_mapel');

        // Tentukan rentang tanggal berdasarkan semester
        if ($semester === 'GANJIL') {
            $startDate = \Carbon\Carbon::createFromDate($year, 7, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, 12, 31)->endOfMonth()->toDateString();
        } else {
            $startDate = \Carbon\Carbon::createFromDate($year, 1, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, 6, 30)->endOfMonth()->toDateString();
        }

        // Ambil semua sesi KBM untuk kelas ini dalam rentang semester/tahun
        $sessionsAll = \App\Models\KbmSession::with(['guruTerjadwal', 'guruAktual'])
            ->where('id_kelas', $kelas->id_kelas)
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->get();

        // Kumpulkan ID guru pengajar di kelas ini
        $teacherIds = $sessionsAll->pluck('id_guru_terjadwal')
            ->merge($sessionsAll->pluck('id_guru_aktual'))
            ->filter()
            ->unique();

        $teachers = \App\Models\Teacher::whereIn('id_guru', $teacherIds)->orderBy('nama_guru')->get();
        $subjects = \App\Models\Subject::orderBy('nama_mapel')->get();

        $teacherStats = $teachers->map(function ($teacher) use ($sessionsAll) {
            $sessions = $sessionsAll->filter(function($s) use ($teacher) {
                return $s->id_guru_terjadwal == $teacher->id_guru || $s->id_guru_aktual == $teacher->id_guru;
            });
            $total = $sessions->count();
            $hadir = $sessions->whereIn('status_guru', ['HADIR', 'TERLAMBAT'])->count();
            $alpa = $sessions->where('status_guru', 'ALPA')->count();

            return [
                'id_guru' => $teacher->id_guru,
                'nama_guru' => $teacher->nama_guru,
                'total_sesi' => $total,
                'hadir' => $hadir,
                'alpa' => $alpa,
                'persentase_kehadiran' => $total > 0 ? round(($hadir / $total) * 100, 1) : 100,
            ];
        });

        $query = \App\Models\KbmSession::with(['subject', 'guruAktual', 'guruTerjadwal', 'attendances.student'])
            ->where('id_kelas', $kelas->id_kelas)
            ->whereBetween('tanggal', [$startDate, $endDate]);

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

        return Inertia::render('WaliKelas/Jurnal', [
            'sessions' => $sessions,
            'kelas' => $kelas,
            'subjects' => $subjects,
            'teacherStats' => $teacherStats,
            'filters' => [
                'year' => (int)$year,
                'semester' => $semester,
                'id_mapel' => $id_mapel ? (int)$id_mapel : null,
            ]
        ]);
    }

    public function pembinaanIndex(Request $request)
    {
        $user = Auth::user();
        
        // Cari kelas yang dibimbing oleh guru ini
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first();
        
        if (!$kelas) {
            return Inertia::render('WaliKelas/Pembinaan', [
                'students' => [],
                'kelas' => null,
                'disciplineHistory' => [],
                'filters' => []
            ]);
        }

        $semester = $request->input('semester', 'GANJIL');
        $year = $request->input('year', date('Y'));

        // Tentukan rentang tanggal
        if ($semester === 'GANJIL') {
            $startDate = \Carbon\Carbon::createFromDate($year, 7, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, 12, 31)->endOfMonth()->toDateString();
        } else {
            $startDate = \Carbon\Carbon::createFromDate($year, 1, 1)->startOfMonth()->toDateString();
            $endDate = \Carbon\Carbon::createFromDate($year, 6, 30)->endOfMonth()->toDateString();
        }

        // Ambil data siswa
        $studentsRaw = \App\Models\Student::where('id_kelas', $kelas->id_kelas)
            ->orderBy('nama_siswa')
            ->get();

        // Ambil semua attendances siswa di kelas ini pada rentang semester (dioptimasi menggunakan GROUP BY)
        $attendances = \Illuminate\Support\Facades\DB::table('student_attendances')
            ->join('kbm_sessions', 'student_attendances.id_kbm_session', '=', 'kbm_sessions.id')
            ->whereIn('student_attendances.id_siswa', $studentsRaw->pluck('id_siswa'))
            ->whereBetween('kbm_sessions.tanggal', [$startDate, $endDate])
            ->select('student_attendances.id_siswa', 'student_attendances.status', \Illuminate\Support\Facades\DB::raw('count(*) as total'))
            ->groupBy('student_attendances.id_siswa', 'student_attendances.status')
            ->get()
            ->groupBy('id_siswa');

        $studentsData = $studentsRaw->map(function($siswa) use ($attendances) {
            $studentAtts = $attendances->get($siswa->id_siswa) ?? collect();
            $hadir = $studentAtts->where('status', 'HADIR')->sum('total');
            $sakit = $studentAtts->where('status', 'SAKIT')->sum('total');
            $izin = $studentAtts->where('status', 'IZIN')->sum('total');
            $alpa = $studentAtts->where('status', 'ALPA')->sum('total');
            $total = $hadir + $sakit + $izin + $alpa;
            $persentase = $total > 0 ? round(($hadir / $total) * 100) : 100;

            return [
                'id_siswa' => $siswa->id_siswa,
                'nama' => $siswa->nama_siswa,
                'nis' => $siswa->nis,
                'hadir' => $hadir,
                'sakit' => $sakit,
                'izin' => $izin,
                'alpa' => $alpa,
                'persentase' => $persentase,
            ];
        });

        // Ambil riwayat tindakan pembinaan
        $disciplineHistory = \App\Models\StudentDiscipline::whereIn('id_siswa', $studentsRaw->pluck('id_siswa'))
            ->with('student')
            ->orderBy('tanggal_tindakan', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('WaliKelas/Pembinaan', [
            'students' => $studentsData,
            'kelas' => $kelas,
            'disciplineHistory' => $disciplineHistory,
            'filters' => [
                'semester' => $semester,
                'year' => (int)$year,
            ]
        ]);
    }

    public function simpanPembinaan(Request $request)
    {
        $request->validate([
            'id_siswa' => 'required|exists:students,id_siswa',
            'kategori_kasus' => 'required|string|in:ABSENSI,AKADEMIK,PERILAKU',
            'kasus_detail' => 'nullable|string',
            'tipe_tindakan' => 'required|string',
            'tanggal_tindakan' => 'required|date',
            'keterangan' => 'nullable|string',
            'tindakan_lanjut' => 'nullable|string',
            'foto_bukti' => 'nullable|image|max:2048', // Max 2MB
        ]);

        $fotoPath = null;
        if ($request->hasFile('foto_bukti')) {
            $file = $request->file('foto_bukti');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->move(public_path('storage/bukti-pembinaan'), $filename);
            $fotoPath = '/storage/bukti-pembinaan/' . $filename;
        }

        \App\Models\StudentDiscipline::create([
            'id_siswa' => $request->id_siswa,
            'kategori_kasus' => $request->kategori_kasus,
            'kasus_detail' => $request->kasus_detail,
            'tipe_tindakan' => $request->tipe_tindakan,
            'tanggal_tindakan' => $request->tanggal_tindakan,
            'keterangan' => $request->keterangan,
            'tindakan_lanjut' => $request->tindakan_lanjut,
            'foto_bukti' => $fotoPath,
        ]);

        return redirect()->back()->with('message', 'Tindakan pembinaan berhasil dicatat.');
    }

    public function hapusPembinaan($id)
    {
        $discipline = \App\Models\StudentDiscipline::findOrFail($id);
        $discipline->delete();

        return redirect()->back()->with('message', 'Catatan pembinaan berhasil dihapus.');
    }

    /**
     * Halaman Penunjukan Petugas Absen (1-2 Siswa), Koreksi Absen Harian Wali Kelas & Notifikasi Bolos Sesi
     */
    public function absenHarianIndex(Request $request)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first();

        if (!$kelas) {
            return Inertia::render('WaliKelas/AbsenHarian', [
                'kelas' => null,
                'tanggal' => now()->toDateString(),
                'students' => [],
                'petugasIds' => [],
                'anomalies' => [],
            ]);
        }

        $tanggal = $request->input('tanggal', now()->toDateString());

        $studentsRaw = \App\Models\Student::where('id_kelas', $kelas->id_kelas)
            ->orderBy('nama_siswa')
            ->get();

        $dailyMap = \App\Models\StudentDailyAttendance::where('id_kelas', $kelas->id_kelas)
            ->where('tanggal', $tanggal)
            ->get()
            ->keyBy('id_siswa');

        $students = $studentsRaw->map(function ($s) use ($dailyMap) {
            $rec = $dailyMap->get($s->id_siswa);
            return [
                'id_siswa' => $s->id_siswa,
                'nis' => $s->nis,
                'nama_siswa' => $s->nama_siswa,
                'is_petugas_absen' => (bool) $s->is_petugas_absen,
                'status' => $rec ? $rec->status : 'HADIR',
                'is_terlambat' => $rec ? (bool) $rec->is_terlambat : false,
                'waktu_datang' => $rec?->waktu_datang,
                'keterangan' => $rec?->keterangan ?? '',
                'recorded_by_role' => $rec?->recorded_by_role,
                'is_locked_walas' => $rec ? (bool) $rec->is_locked_walas : false,
                'has_record' => $rec !== null,
            ];
        })->values();

        $petugasIds = $studentsRaw->where('is_petugas_absen', true)->pluck('id_siswa')->map(fn ($id) => (int) $id)->values();

        $anomalies = \App\Models\AttendanceAnomaly::with(['student', 'subject', 'teacher'])
            ->where('id_kelas', $kelas->id_kelas)
            ->orderBy('is_resolved')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'tanggal' => $a->tanggal?->format('Y-m-d'),
                'nama_siswa' => $a->student?->nama_siswa ?? '-',
                'nis' => $a->student?->nis ?? '-',
                'mapel' => $a->subject?->nama_mapel ?? '-',
                'guru' => $a->teacher?->nama_guru ?? '-',
                'status_sebelumnya' => $a->status_sebelumnya,
                'deskripsi' => $a->deskripsi,
                'is_resolved' => (bool) $a->is_resolved,
                'resolved_note' => $a->resolved_note,
            ])->values();

        $dailyLink = \App\Models\ClassDailyLink::getOrCreateForDate((int) $kelas->id_kelas, $tanggal, $user->id);
        $missedPastDates = app(\App\Services\MissedAttendanceAuditService::class)
            ->getMissedPastDatesForClass((int) $kelas->id_kelas, 30);

        return Inertia::render('WaliKelas/AbsenHarian', [
            'kelas' => $kelas,
            'tanggal' => $tanggal,
            'students' => $students,
            'petugasIds' => $petugasIds,
            'anomalies' => $anomalies,
            'allowStudentBackfill' => (bool) $kelas->allow_student_backfill_attendance,
            'missedPastDates' => $missedPastDates,
            'dailyLink' => [
                'id' => $dailyLink->id,
                'share_token' => $dailyLink->share_token,
                'share_url' => url('/pantau-kelas/' . $dailyLink->share_token),
                'foto_kegiatan_pagi' => $dailyLink->foto_kegiatan_pagi ?? [],
                'catatan_pagi' => $dailyLink->catatan_pagi ?? '',
                'is_active' => (bool) $dailyLink->is_active,
                'show_ranking' => (bool) $dailyLink->show_ranking,
            ],
        ]);
    }

    /**
     * Wali Kelas menunjuk maksimal 2 siswa aktif di kelasnya sebagai Petugas Absen Kelas
     */
    public function simpanPetugasAbsen(Request $request)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $validated = $request->validate([
            'petugas_ids' => 'nullable|array|max:2',
            'petugas_ids.*' => 'integer|exists:students,id_siswa',
        ], [
            'petugas_ids.max' => 'Maksimal hanya 2 siswa yang dapat ditunjuk sebagai Petugas Absen Kelas.',
        ]);

        $ids = collect($validated['petugas_ids'] ?? [])->map(fn ($v) => (int) $v)->unique()->take(2)->values();

        \Illuminate\Support\Facades\DB::transaction(function () use ($kelas, $ids) {
            \App\Models\Student::where('id_kelas', $kelas->id_kelas)->update(['is_petugas_absen' => false]);
            if ($ids->isNotEmpty()) {
                \App\Models\Student::where('id_kelas', $kelas->id_kelas)
                    ->whereIn('id_siswa', $ids)
                    ->update(['is_petugas_absen' => true]);
            }
        });

        return redirect()->back()->with('success', 'Petugas Absen Kelas berhasil diperbarui!');
    }

    /**
     * Wali Kelas menyimpan / mengoreksi Absensi Harian Kelas
     */
    public function simpanAbsenHarian(Request $request)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $validated = $request->validate([
            'tanggal' => 'required|date',
            'records' => 'required|array',
            'records.*.id_siswa' => 'required|integer|exists:students,id_siswa',
            'records.*.status' => 'required|in:HADIR,SAKIT,IZIN,ALPA',
            'records.*.keterangan' => 'nullable|string|max:255',
        ]);

        $tanggal = $validated['tanggal'];
        $validStudentIds = \App\Models\Student::where('id_kelas', $kelas->id_kelas)->pluck('id_siswa')->flip();

        \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $kelas, $tanggal, $validStudentIds, $user) {
            foreach ($validated['records'] as $row) {
                $idSiswa = (int) $row['id_siswa'];
                if (!$validStudentIds->has($idSiswa)) {
                    continue;
                }

                $existing = \App\Models\StudentDailyAttendance::where('id_siswa', $idSiswa)
                    ->where('tanggal', $tanggal)
                    ->first();

                $newStatus = $row['status'];
                $isTerlambat = ($newStatus === 'HADIR' && $existing) ? $existing->is_terlambat : false;
                // Tandai dikunci Wali Kelas jika Wali Kelas mengubah status yang tadinya sudah tercatat atau mengisi S/I/A
                $lockWalas = ($newStatus !== 'HADIR') || ($existing && $existing->status !== $newStatus) || ($existing && $existing->is_locked_walas);

                \App\Models\StudentDailyAttendance::updateOrCreate(
                    ['id_siswa' => $idSiswa, 'tanggal' => $tanggal],
                    [
                        'id_kelas' => $kelas->id_kelas,
                        'status' => $newStatus,
                        'is_terlambat' => $isTerlambat,
                        'waktu_datang' => $isTerlambat ? $existing?->waktu_datang : null,
                        'keterangan' => $row['keterangan'] ?? null,
                        'recorded_by_role' => 'WALI_KELAS',
                        'recorded_by_user_id' => $user->id,
                        'is_locked_walas' => $lockWalas,
                    ]
                );

                // Sinkronkan ke sesi KBM AKTIF pada tanggal tersebut yang masih default SYSTEM
                $activeSessionIds = \App\Models\KbmSession::where('tanggal', $tanggal)
                    ->where('id_kelas', $kelas->id_kelas)
                    ->where('status_sesi', 'AKTIF')
                    ->pluck('id');

                if ($activeSessionIds->isNotEmpty()) {
                    \App\Models\StudentAttendance::whereIn('id_kbm_session', $activeSessionIds)
                        ->where('id_siswa', $idSiswa)
                        ->where('metode', 'SYSTEM')
                        ->update(['status' => $newStatus]);
                }
            }
        });

        return redirect()->back()->with('success', "Absensi harian kelas {$kelas->nama_kelas} tanggal {$tanggal} berhasil disimpan.");
    }

    public function resolveAnomaly(Request $request, $id)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $anomaly = \App\Models\AttendanceAnomaly::where('id', $id)
            ->where('id_kelas', $kelas->id_kelas)
            ->firstOrFail();

        $anomaly->update([
            'is_resolved' => true,
            'resolved_note' => $request->input('resolved_note', 'Ditindaklanjuti oleh Wali Kelas'),
        ]);

        return redirect()->back()->with('success', 'Notifikasi anomali kehadiran telah ditandai selesai diperiksa.');
    }

    /**
     * Wali Kelas mereset/mengacak ulang Token Link Dinamis Harian (jika bocor ke luar grup wali murid)
     */
    public function regenerateDailyLinkToken(Request $request)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $validated = $request->validate(['tanggal' => 'required|date']);
        $link = \App\Models\ClassDailyLink::getOrCreateForDate((int) $kelas->id_kelas, $validated['tanggal'], $user->id);
        $link->update([
            'share_token' => \App\Models\ClassDailyLink::generateToken(),
            'is_active' => true,
        ]);

        return redirect()->back()->with('success', 'Link dinamis wali murid berhasil diacak ulang! Link lama sudah tidak berlaku.');
    }

    /**
     * Wali Kelas mengatur status aktif link atau visibilitas peringkat berjalan
     */
    public function updateDailyLinkSettings(Request $request)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $validated = $request->validate([
            'tanggal' => 'required|date',
            'is_active' => 'required|boolean',
            'show_ranking' => 'required|boolean',
            'catatan_pagi' => 'nullable|string|max:255',
        ]);

        $link = \App\Models\ClassDailyLink::getOrCreateForDate((int) $kelas->id_kelas, $validated['tanggal'], $user->id);
        $link->update([
            'is_active' => $validated['is_active'],
            'show_ranking' => $validated['show_ranking'],
            'catatan_pagi' => $request->has('catatan_pagi') ? $validated['catatan_pagi'] : $link->catatan_pagi,
        ]);

        return redirect()->back()->with('success', 'Pengaturan link pantau wali murid berhasil diperbarui.');
    }

    /**
     * Wali Kelas membuka / menutup akses sementara bagi Petugas Absen Siswa untuk mengisi absensi tanggal yang kelewat
     */
    public function toggleStudentBackfill(Request $request)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $nextState = $request->has('allow')
            ? $request->boolean('allow')
            : !(bool) $kelas->allow_student_backfill_attendance;

        $kelas->update([
            'allow_student_backfill_attendance' => $nextState,
        ]);

        $msg = $nextState
            ? "Akses isi absensi kelewat untuk Petugas Kelas {$kelas->nama_kelas} DIBUKA sementara."
            : "Akses isi absensi kelewat untuk Petugas Kelas {$kelas->nama_kelas} DITUTUP kembali (hanya hari ini).";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Halaman input kelengkapan KHS STS & Rapor Akhir (Kepribadian, Catatan, Ekskul, Prestasi, Override S/I/A)
     * serta tombol cetak resmi khusus Wali Kelas.
     */
    public function raporKelengkapanIndex(Request $request)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::with('waliKelas:id_guru,nama_guru')
            ->where('id_guru_wali', $user->id_guru)
            ->first();

        $periode = strtoupper((string) $request->input('periode', 'STS'));
        if (!in_array($periode, ['STS', 'SAS'], true)) {
            $periode = 'STS';
        }

        $setting = \App\Models\AppSetting::current();
        $academicYear = $setting->academic_year ?? '2026/2027';
        $semester = $setting->active_semester ?? 'GANJIL';

        if (!$kelas) {
            return Inertia::render('WaliKelas/KelengkapanRapor', [
                'isAdmin' => false,
                'classes' => [],
                'selectedKelasId' => null,
                'kelas' => null,
                'periode' => $periode,
                'academicYear' => $academicYear,
                'semester' => $semester,
                'students' => [],
                'subjects' => [],
            ]);
        }

        $printService = new \App\Services\ReportPrintService();
        $payload = $periode === 'STS'
            ? $printService->buildKhsStsPayload($kelas->id_kelas)
            : $printService->buildRaporAkhirPayload($kelas->id_kelas);

        $notesMap = \App\Models\StudentReportWalasNote::where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->where('periode', $periode)
            ->whereIn('id_siswa', collect($payload['reports'])->pluck('student.id_siswa'))
            ->get()
            ->keyBy('id_siswa');

        $studentsData = [];
        foreach ($payload['reports'] as $rep) {
            $sid = (int) $rep['student']['id_siswa'];
            $note = $notesMap->get($sid);
            $abs = $periode === 'STS' ? $rep['kehadiran'] : $rep['ketidakhadiran'];

            $studentsData[] = [
                'id_siswa' => $sid,
                'nama_siswa' => $rep['student']['nama_siswa'],
                'nis' => $rep['student']['nis'],
                'peringkat' => $rep['peringkat'],
                'kelakuan' => $note?->kelakuan ?: 'B',
                'kerajinan' => $note?->kerajinan ?: 'B',
                'kerapihan' => $note?->kerapihan ?: 'B',
                'catatan_walas' => $note?->catatan_walas ?? '',
                'prestasi_catatan' => $note?->prestasi_catatan ?? '',
                'ekstrakurikuler' => $note?->ekstrakurikuler ?? [],
                'sakit_override' => $note?->sakit_override,
                'izin_override' => $note?->izin_override,
                'alpa_override' => $note?->alpa_override,
                'absensi' => $abs,
                'capaian_items' => [],
            ];
        }

        return Inertia::render('WaliKelas/KelengkapanRapor', [
            'isAdmin' => false,
            'classes' => [$kelas],
            'selectedKelasId' => (int) $kelas->id_kelas,
            'kelas' => $kelas,
            'periode' => $periode,
            'academicYear' => $academicYear,
            'semester' => $semester,
            'students' => $studentsData,
            'subjects' => [],
        ]);
    }

    public function saveRaporKelengkapan(Request $request)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $validated = $request->validate([
            'id_siswa' => 'required|integer|exists:students,id_siswa',
            'periode' => 'required|in:STS,SAS',
            'kelakuan' => 'nullable|in:A,B,C',
            'kerajinan' => 'nullable|in:A,B,C',
            'kerapihan' => 'nullable|in:A,B,C',
            'catatan_walas' => 'nullable|string|max:1000',
            'prestasi_catatan' => 'nullable|string|max:500',
            'ekstrakurikuler' => 'nullable|array|max:10',
            'ekstrakurikuler.*.nama' => 'nullable|string|max:150',
            'ekstrakurikuler.*.keterangan' => 'nullable|string|max:500',
            'sakit_override' => 'nullable|integer|min:0|max:200',
            'izin_override' => 'nullable|integer|min:0|max:200',
            'alpa_override' => 'nullable|integer|min:0|max:200',
        ]);

        // Pastikan siswa memang berasal dari kelas perwalian guru ini
        $student = \App\Models\Student::where('id_kelas', $kelas->id_kelas)
            ->where('id_siswa', (int) $validated['id_siswa'])
            ->firstOrFail();

        $setting = \App\Models\AppSetting::current();
        $cleanEkskul = (new \App\Services\ReportPrintService())->sanitizeEkstrakurikuler($validated['ekstrakurikuler'] ?? []);

        \App\Models\StudentReportWalasNote::updateOrCreate(
            [
                'id_siswa' => (int) $student->id_siswa,
                'academic_year' => $setting->academic_year ?? '2026/2027',
                'semester' => $setting->active_semester ?? 'GANJIL',
                'periode' => $validated['periode'],
            ],
            [
                'kelakuan' => $validated['kelakuan'] ?? null,
                'kerajinan' => $validated['kerajinan'] ?? null,
                'kerapihan' => $validated['kerapihan'] ?? null,
                'catatan_walas' => $validated['catatan_walas'] ?? null,
                'prestasi_catatan' => $validated['prestasi_catatan'] ?? null,
                'ekstrakurikuler' => $cleanEkskul,
                'sakit_override' => $validated['sakit_override'] ?? null,
                'izin_override' => $validated['izin_override'] ?? null,
                'alpa_override' => $validated['alpa_override'] ?? null,
                'updated_by' => $user->id,
            ]
        );

        return back()->with('success', "Data kelengkapan rapor {$student->nama_siswa} berhasil disimpan.");
    }

    public function printKhsSts(Request $request, $id_siswa = null)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $targetSiswaId = null;
        if ($id_siswa !== null) {
            $student = \App\Models\Student::where('id_kelas', $kelas->id_kelas)
                ->where('id_siswa', (int) $id_siswa)
                ->firstOrFail();
            $targetSiswaId = (int) $student->id_siswa;
        }

        $payload = (new \App\Services\ReportPrintService())->buildKhsStsPayload((int) $kelas->id_kelas, $targetSiswaId);

        return Inertia::render('Reports/PrintKhsSts', [
            'header' => $payload['header'],
            'reports' => $payload['reports'],
            'backUrl' => '/walikelas/rapor-kelengkapan?periode=STS',
        ]);
    }

    public function printRaporAkhir(Request $request, $id_siswa = null)
    {
        $user = Auth::user();
        $kelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->firstOrFail();

        $targetSiswaId = null;
        if ($id_siswa !== null) {
            $student = \App\Models\Student::where('id_kelas', $kelas->id_kelas)
                ->where('id_siswa', (int) $id_siswa)
                ->firstOrFail();
            $targetSiswaId = (int) $student->id_siswa;
        }

        $payload = (new \App\Services\ReportPrintService())->buildRaporAkhirPayload((int) $kelas->id_kelas, $targetSiswaId);

        return Inertia::render('Reports/PrintRaporAkhir', [
            'header' => $payload['header'],
            'reports' => $payload['reports'],
            'backUrl' => '/walikelas/rapor-kelengkapan?periode=SAS',
        ]);
    }
}
