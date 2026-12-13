<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\ClassDailyLink;
use App\Models\ClassSubject;
use App\Models\KbmSession;
use App\Models\ReportCard;
use App\Models\SchoolGradingConfig;
use App\Models\Student;
use App\Models\StudentAssessmentScore;
use App\Models\StudentAttendance;
use App\Models\StudentDailyAttendance;
use App\Models\StudentDiscipline;
use Carbon\Carbon;
use Inertia\Inertia;

class PublicClassMonitorController extends Controller
{
    /**
     * Portal Publik Wali Murid (100% Read-Only, Tanpa Login, via Token Dinamis Harian)
     */
    public function show(string $token)
    {
        $link = ClassDailyLink::with(['clas.waliKelas'])
            ->where('share_token', $token)
            ->where('is_active', true)
            ->first();

        if (!$link || !$link->clas) {
            abort(404, 'Tautan laporan kelas tidak ditemukan atau telah dinonaktifkan oleh Wali Kelas.');
        }

        $kelas = $link->clas;
        $idKelas = (int) $kelas->id_kelas;
        $tanggal = $link->tanggal instanceof Carbon ? $link->tanggal->toDateString() : substr((string) $link->tanggal, 0, 10);
        $setting = AppSetting::current();

        // Tentukan rentang semester berjalan untuk rekap kehadiran & keterlambatan semester per anak
        $dateObj = Carbon::parse($tanggal);
        $semStart = $dateObj->month >= 7
            ? Carbon::create($dateObj->year, 7, 1)->toDateString()
            : Carbon::create($dateObj->year, 1, 1)->toDateString();
        $semEnd = $dateObj->month >= 7
            ? Carbon::create($dateObj->year, 12, 31)->toDateString()
            : Carbon::create($dateObj->year, 6, 30)->toDateString();

        $students = Student::where('id_kelas', $idKelas)
            ->orderBy('nama_siswa')
            ->get(['id_siswa', 'nis', 'nisn', 'nama_siswa']);

        $studentIds = $students->pluck('id_siswa');

        // =========================================================================
        // 1. KEHADIRAN HARIAN & KETERLAMBATAN PADA TANGGAL LINK
        // =========================================================================
        $dailyTodayMap = StudentDailyAttendance::where('id_kelas', $idKelas)
            ->where('tanggal', $tanggal)
            ->get()
            ->keyBy('id_siswa');

        $lateTodayMap = StudentDiscipline::whereIn('id_siswa', $studentIds)
            ->where('tanggal_tindakan', $tanggal)
            ->whereRaw("UPPER(kategori_kasus) = 'ABSENSI'")
            ->where('kasus_detail', 'TERLAMBAT DATANG')
            ->orderByDesc('id')
            ->get()
            ->groupBy('id_siswa');

        $attendanceSummary = [
            'total' => $students->count(),
            'hadir' => 0,
            'terlambat' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alpa' => 0,
            'sudah_diinput' => $dailyTodayMap->isNotEmpty(),
        ];

        $dailyList = $students->map(function ($s) use ($dailyTodayMap, $lateTodayMap, &$attendanceSummary) {
            $rec = $dailyTodayMap->get($s->id_siswa);
            $lateRec = $lateTodayMap->get($s->id_siswa)?->first();

            $status = $rec ? $rec->status : 'HADIR';
            $isTerlambat = ($rec && $rec->is_terlambat) || ($lateRec !== null && $status === 'HADIR');
            $waktuDatang = $rec?->waktu_datang
                ? substr($rec->waktu_datang, 0, 5)
                : ($lateRec?->created_at ? $lateRec->created_at->format('H:i') : null);
            $alasanTelat = $lateRec?->keterangan ?: ($isTerlambat ? ($rec?->keterangan ?: 'Terlambat tiba di sekolah') : null);

            if ($status === 'HADIR') $attendanceSummary['hadir']++;
            elseif ($status === 'SAKIT') $attendanceSummary['sakit']++;
            elseif ($status === 'IZIN') $attendanceSummary['izin']++;
            elseif ($status === 'ALPA') $attendanceSummary['alpa']++;

            if ($isTerlambat && $status === 'HADIR') {
                $attendanceSummary['terlambat']++;
            }

            return [
                'id_siswa' => $s->id_siswa,
                'nis' => $s->nis,
                'nama_siswa' => $s->nama_siswa,
                'status' => $status,
                'is_terlambat' => $isTerlambat,
                'waktu_datang' => $waktuDatang,
                'alasan_terlambat' => $alasanTelat,
                'tindakan_piket' => $lateRec?->tipe_tindakan,
                'keterangan' => !$isTerlambat ? ($rec?->keterangan ?? null) : null,
            ];
        })->values();

        // =========================================================================
        // 2. TIMELINE LIVE KEGIATAN KBM HARI INI (GURU MASUK KELAS + FOTO + MATERI)
        // =========================================================================
        $sessionsRaw = KbmSession::with(['subject:id_mapel,nama_mapel', 'guruAktual:id_guru,nama_guru', 'attendances.student'])
            ->where('id_kelas', $idKelas)
            ->where('tanggal', $tanggal)
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->orderBy('jam_ke')
            ->orderBy('id')
            ->get();

        // Gabungkan blok JP berurutan untuk mapel & guru yang sama pada Mode Pro agar tidak tampil berulang
        $groupedSessions = collect();
        foreach ($sessionsRaw as $ses) {
            $blockKey = ($ses->mode_sesi === 'SIMPLE' || $ses->jam_ke === null)
                ? 'simple_' . $ses->id
                : 'pro_' . $ses->id_mapel . '_' . $ses->id_guru_aktual . '_' . $ses->status_sesi;

            if ($groupedSessions->has($blockKey)) {
                $existingBlock = $groupedSessions->get($blockKey);
                $existingBlock['jumlah_jp'] += ($ses->jumlah_jp ?: 1);
                if (!$existingBlock['foto_kbm'] && $ses->foto_selfie) {
                    $existingBlock['foto_kbm'] = $ses->foto_selfie;
                }
                if ((!$existingBlock['materi_log'] || $existingBlock['materi_log'] === 'Belum ada catatan topik/materi dari guru.') && $ses->materi_log) {
                    $existingBlock['materi_log'] = $ses->materi_log;
                }
                $groupedSessions->put($blockKey, $existingBlock);
                continue;
            }

            $hadirCount = $ses->attendances->where('status', 'HADIR')->count();
            $absentInSession = $ses->attendances
                ->where('status', '!=', 'HADIR')
                ->map(fn ($a) => [
                    'nama_siswa' => $a->student?->nama_siswa ?? '-',
                    'status' => $a->status === 'ALPA' ? 'ALFA' : $a->status,
                ])->values();

            $groupedSessions->put($blockKey, [
                'id' => $ses->id,
                'mapel' => $ses->subject?->nama_mapel ?? 'Mata Pelajaran',
                'guru' => $ses->guruAktual?->nama_guru ?? 'Guru Pengajar',
                'status_sesi' => $ses->status_sesi,
                'waktu_mulai' => $ses->waktu_scan_masuk ? $ses->waktu_scan_masuk->format('H:i') : null,
                'waktu_selesai' => $ses->waktu_scan_keluar ? $ses->waktu_scan_keluar->format('H:i') : null,
                'jam_ke' => $ses->jam_ke,
                'jumlah_jp' => (int) ($ses->jumlah_jp ?: 1),
                'materi_log' => $ses->materi_log ?: 'Belum ada catatan topik/materi dari guru.',
                'foto_kbm' => $ses->foto_selfie,
                'hadir_count' => $hadirCount,
                'tidak_hadir_count' => $absentInSession->count(),
                'tidak_hadir_list' => $absentInSession,
            ]);
        }
        $kbmTimeline = $groupedSessions->values();

        // =========================================================================
        // 3. MONITORING NILAI BERJALAN, PERINGKAT KELAS, & DETAIL PER ANAK (BATCH)
        // =========================================================================
        $config = SchoolGradingConfig::where('tipe_rapor', 'AKHIR_SEMESTER')->where('is_active', true)->first()
            ?? SchoolGradingConfig::where('tipe_rapor', 'TENGAH_SEMESTER')->where('is_active', true)->first()
            ?? new SchoolGradingConfig([
                'bobot_absensi' => 10,
                'bobot_formatif' => 40,
                'bobot_sts' => 25,
                'bobot_sas' => 25,
            ]);

        $classSubjects = ClassSubject::with([
            'subject:id_mapel,nama_mapel,kategori_mapel,kkm',
            'guruMutlak:id_guru,nama_guru',
        ])
            ->where('id_kelas', $idKelas)
            ->get()
            ->sortBy(fn ($cs) => $cs->subject?->nama_mapel ?? '')
            ->values();

        $assessmentsAll = Assessment::where('id_kelas', $idKelas)
            ->orderBy('tanggal')
            ->orderBy('id_assessment')
            ->get();

        $scoresByAssessment = StudentAssessmentScore::whereIn('id_assessment', $assessmentsAll->pluck('id_assessment'))
            ->whereIn('id_siswa', $studentIds)
            ->whereNotNull('nilai')
            ->get()
            ->groupBy(fn ($sc) => $sc->id_siswa . '_' . $sc->id_assessment);

        $reportCardsMap = ReportCard::whereIn('id_class_subject', $classSubjects->pluck('id_class_subject'))
            ->whereIn('id_siswa', $studentIds)
            ->get()
            ->keyBy(fn ($rc) => $rc->id_siswa . '_' . $rc->id_class_subject);

        // Kehadiran semester per siswa (harian & keterlambatan & per mapel)
        $semesterDailyBySiswa = StudentDailyAttendance::whereIn('id_siswa', $studentIds)
            ->whereBetween('tanggal', [$semStart, $semEnd])
            ->get()
            ->groupBy('id_siswa');

        $semesterLateBySiswa = StudentDiscipline::whereIn('id_siswa', $studentIds)
            ->whereBetween('tanggal_tindakan', [$semStart, $semEnd])
            ->whereRaw("UPPER(kategori_kasus) = 'ABSENSI'")
            ->where('kasus_detail', 'TERLAMBAT DATANG')
            ->orderByDesc('tanggal_tindakan')
            ->get()
            ->groupBy('id_siswa');

        $completedSessionsClass = KbmSession::where('id_kelas', $idKelas)
            ->whereBetween('tanggal', [$semStart, $semEnd])
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->get(['id', 'id_mapel']);

        $sessionCountByMapel = $completedSessionsClass->groupBy('id_mapel')->map->count();
        $sessionMapelLookup = $completedSessionsClass->pluck('id_mapel', 'id');

        $presentSessionAtts = StudentAttendance::whereIn('id_kbm_session', $completedSessionsClass->pluck('id'))
            ->whereIn('id_siswa', $studentIds)
            ->where('status', 'HADIR')
            ->get(['id_kbm_session', 'id_siswa']);

        $presentCountBySiswaMapel = [];
        foreach ($presentSessionAtts as $pa) {
            $mId = $sessionMapelLookup[$pa->id_kbm_session] ?? null;
            if ($mId) {
                $k = $pa->id_siswa . '_' . $mId;
                $presentCountBySiswaMapel[$k] = ($presentCountBySiswaMapel[$k] ?? 0) + 1;
            }
        }

        $assessmentsByMapel = $assessmentsAll->groupBy('id_mapel');

        $studentProfiles = [];
        foreach ($students as $siswa) {
            $sid = $siswa->id_siswa;
            $subjectsBreakdown = [];
            $runningScores = [];

            foreach ($classSubjects as $cs) {
                $mid = $cs->id_mapel;
                $kkm = (int) ($cs->subject?->kkm ?? ($setting->default_kkm ?? 75));
                $mapelAssessments = $assessmentsByMapel->get($mid, collect());

                $formatifVals = [];
                $stsVal = null;
                $sasVal = null;
                $asesmenItems = [];

                foreach ($mapelAssessments as $as) {
                    $scRow = $scoresByAssessment->get($sid . '_' . $as->id_assessment)?->first();
                    if (!$scRow) {
                        continue;
                    }
                    $val = round((float) $scRow->nilai, 1);
                    $bentukUpper = strtoupper(trim((string) $as->bentuk_asesmen));

                    $asesmenItems[] = [
                        'nama' => $as->nama_asesmen,
                        'kategori' => $as->kategori,
                        'bentuk' => $as->bentuk_asesmen,
                        'tanggal' => $as->tanggal,
                        'nilai' => $val,
                    ];

                    if (in_array($bentukUpper, ['STS', 'SUMATIF TENGAH SEMESTER'], true)) {
                        $stsVal = $val;
                    } elseif (in_array($bentukUpper, ['SAS', 'SUMATIF AKHIR SEMESTER'], true)) {
                        $sasVal = $val;
                    } else {
                        $formatifVals[] = $val;
                    }
                }

                $rc = $reportCardsMap->get($sid . '_' . $cs->id_class_subject);
                if ($sasVal === null && $rc && $rc->nilai_sas > 0) {
                    $sasVal = (float) $rc->nilai_sas;
                }

                $avgFormatif = count($formatifVals) > 0
                    ? round(array_sum($formatifVals) / count($formatifVals), 1)
                    : null;

                $totSesMapel = (int) ($sessionCountByMapel[$mid] ?? 0);
                $presSesMapel = (int) ($presentCountBySiswaMapel[$sid . '_' . $mid] ?? 0);
                $absMapelPct = $totSesMapel > 0 ? round(($presSesMapel / $totSesMapel) * 100, 1) : 100.0;

                // Hitung Nilai Berjalan Mapel hanya apabila sudah ada minimal 1 nilai akademik masuk
                $nilaiBerjalan = null;
                $hasAcademicScore = ($avgFormatif !== null) || ($stsVal !== null) || ($sasVal !== null) || ($rc && $rc->nilai_akhir > 0);

                if ($hasAcademicScore) {
                    if ($avgFormatif === null && $stsVal === null && $sasVal === null && $rc && $rc->nilai_akhir > 0) {
                        $nilaiBerjalan = round((float) $rc->nilai_akhir, 1);
                    } else {
                        $wSum = 0.0;
                        $wTotal = 0.0;

                        if ($avgFormatif !== null && $config->bobot_formatif > 0) {
                            $wSum += $avgFormatif * $config->bobot_formatif;
                            $wTotal += $config->bobot_formatif;
                        }
                        if ($stsVal !== null && $config->bobot_sts > 0) {
                            $wSum += $stsVal * $config->bobot_sts;
                            $wTotal += $config->bobot_sts;
                        }
                        if ($sasVal !== null && $config->bobot_sas > 0) {
                            $wSum += $sasVal * $config->bobot_sas;
                            $wTotal += $config->bobot_sas;
                        }
                        if ($totSesMapel > 0 && $config->bobot_absensi > 0) {
                            $wSum += $absMapelPct * $config->bobot_absensi;
                            $wTotal += $config->bobot_absensi;
                        }

                        if ($wTotal > 0) {
                            $nilaiBerjalan = round($wSum / $wTotal, 1);
                        } else {
                            $avail = array_values(array_filter([$avgFormatif, $stsVal, $sasVal], fn ($v) => $v !== null));
                            $nilaiBerjalan = count($avail) > 0 ? round(array_sum($avail) / count($avail), 1) : null;
                        }
                    }
                }

                if ($nilaiBerjalan !== null) {
                    $runningScores[] = $nilaiBerjalan;
                }

                $subjectsBreakdown[] = [
                    'id_mapel' => $mid,
                    'nama_mapel' => $cs->subject?->nama_mapel ?? '-',
                    'guru' => $cs->guruMutlak?->nama_guru ?? '-',
                    'kkm' => $kkm,
                    'rata_tugas' => $avgFormatif,
                    'sts' => $stsVal,
                    'sas' => $sasVal,
                    'kehadiran_pct' => $absMapelPct,
                    'nilai_berjalan' => $nilaiBerjalan,
                    'tuntas' => $nilaiBerjalan !== null ? ($nilaiBerjalan >= $kkm) : null,
                    'asesmen_items' => $asesmenItems,
                ];
            }

            $semDaily = $semesterDailyBySiswa->get($sid, collect());
            $semLate = $semesterLateBySiswa->get($sid, collect());

            $dHadir = $semDaily->where('status', 'HADIR')->count();
            $dSakit = $semDaily->where('status', 'SAKIT')->count();
            $dIzin = $semDaily->where('status', 'IZIN')->count();
            $dAlpa = $semDaily->where('status', 'ALPA')->count();
            $dTelat = max($semDaily->where('is_terlambat', true)->count(), $semLate->count());
            $dTotal = $semDaily->count();
            $dPct = $dTotal > 0 ? round(($dHadir / $dTotal) * 100, 1) : 100.0;

            $rataRata = count($runningScores) > 0
                ? round(array_sum($runningScores) / count($runningScores), 2)
                : null;

            $studentProfiles[] = [
                'id_siswa' => $sid,
                'nis' => $siswa->nis,
                'nama_siswa' => $siswa->nama_siswa,
                'rata_rata_nilai' => $rataRata,
                'mapel_dinilai' => count($runningScores),
                'total_mapel' => $classSubjects->count(),
                'kehadiran_pct' => $dPct,
                'rekap_semester' => [
                    'hadir' => $dHadir,
                    'terlambat' => $dTelat,
                    'sakit' => $dSakit,
                    'izin' => $dIzin,
                    'alpa' => $dAlpa,
                ],
                'riwayat_terlambat' => $semLate->take(10)->map(fn ($l) => [
                    'tanggal' => $l->tanggal_tindakan,
                    'waktu' => $l->created_at ? $l->created_at->format('H:i') : null,
                    'alasan' => $l->keterangan ?: 'Terlambat datang',
                    'tindakan' => $l->tipe_tindakan,
                ])->values(),
                'subjects' => $subjectsBreakdown,
            ];
        }

        // Urutkan untuk Peringkat Berjalan (nilai tertinggi -> jumlah mapel dinilai -> % kehadiran -> nama)
        $ranked = $studentProfiles;
        usort($ranked, function ($a, $b) {
            if ($a['rata_rata_nilai'] === null && $b['rata_rata_nilai'] !== null) return 1;
            if ($a['rata_rata_nilai'] !== null && $b['rata_rata_nilai'] === null) return -1;
            if ($a['rata_rata_nilai'] !== $b['rata_rata_nilai']) {
                return $b['rata_rata_nilai'] <=> $a['rata_rata_nilai'];
            }
            if ($a['mapel_dinilai'] !== $b['mapel_dinilai']) {
                return $b['mapel_dinilai'] <=> $a['mapel_dinilai'];
            }
            if ($a['kehadiran_pct'] !== $b['kehadiran_pct']) {
                return $b['kehadiran_pct'] <=> $a['kehadiran_pct'];
            }
            return strcmp($a['nama_siswa'], $b['nama_siswa']);
        });

        $rankByStudentId = [];
        foreach ($ranked as $index => &$item) {
            $rankNum = $index + 1;
            $item['peringkat'] = $link->show_ranking ? $rankNum : null;
            $rankByStudentId[$item['id_siswa']] = $link->show_ranking ? $rankNum : null;
        }
        unset($item);

        // Sisipkan peringkat ke daftar profil alfabetis juga untuk dropdown "Pilih Detail 1 Anak"
        foreach ($studentProfiles as &$prof) {
            $prof['peringkat'] = $rankByStudentId[$prof['id_siswa']] ?? null;
        }
        unset($prof);

        $leaderboard = $link->show_ranking
            ? array_map(fn ($r) => [
                'peringkat' => $r['peringkat'],
                'id_siswa' => $r['id_siswa'],
                'nis' => $r['nis'],
                'nama_siswa' => $r['nama_siswa'],
                'rata_rata_nilai' => $r['rata_rata_nilai'],
                'mapel_dinilai' => $r['mapel_dinilai'],
                'total_mapel' => $r['total_mapel'],
                'kehadiran_pct' => $r['kehadiran_pct'],
            ], $ranked)
            : [];

        return Inertia::render('Public/PantauKelas', [
            'schoolName' => $setting->branch_name ?? 'LMS Sekolah',
            'academicYear' => $setting->academic_year ?? '2026/2027',
            'semester' => $setting->active_semester ?? 'GANJIL',
            'tanggal' => $tanggal,
            'kelas' => [
                'id_kelas' => $idKelas,
                'nama_kelas' => $kelas->nama_kelas,
                'shift' => $kelas->shift_operasional ?? 'PAGI',
                'wali_kelas' => $kelas->waliKelas?->nama_guru ?? '-',
            ],
            'morningActivity' => [
                'photos' => $link->foto_kegiatan_pagi ?? [],
                'caption' => $link->catatan_pagi,
            ],
            'attendanceSummary' => $attendanceSummary,
            'dailyList' => $dailyList,
            'kbmTimeline' => $kbmTimeline,
            'showRanking' => (bool) $link->show_ranking,
            'leaderboard' => $leaderboard,
            'studentProfiles' => $studentProfiles,
            'lastUpdated' => now()->format('H:i:s'),
        ]);
    }
}
