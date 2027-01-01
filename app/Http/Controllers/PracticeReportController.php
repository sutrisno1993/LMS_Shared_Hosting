<?php

namespace App\Http\Controllers;

use App\Models\Clas;
use App\Models\Student;
use App\Models\StudentPracticeProgress;
use App\Models\StudentPracticeSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class PracticeReportController extends Controller
{
    private const CATEGORIES = [
        ['slug' => 'literasi', 'nama' => 'Literasi'],
        ['slug' => 'numerasi', 'nama' => 'Numerasi'],
        ['slug' => 'literasi-digital', 'nama' => 'Literasi Digital'],
        ['slug' => 'pemecahan-masalah', 'nama' => 'Pemecahan Masalah'],
        ['slug' => 'logika-penalaran', 'nama' => 'Logika & Penalaran'],
    ];

    public function adminIndex(Request $request)
    {
        return Inertia::render('Monitoring/PerkembanganGiapApp', $this->buildReportPayload($request, null, 'admin'));
    }

    public function walikelasIndex(Request $request)
    {
        $user = Auth::user();
        $kelas = Clas::where('id_guru_wali', $user->id_guru)->first();

        return Inertia::render('Monitoring/PerkembanganGiapApp', $this->buildReportPayload($request, $kelas, 'walikelas'));
    }

    public function exportAdmin(Request $request)
    {
        $payload = $this->buildReportPayload($request, null, 'admin');
        return $this->streamCsv($payload['students'], 'laporan-giapapp-sekolah.csv');
    }

    public function exportWalikelas(Request $request)
    {
        $user = Auth::user();
        $kelas = Clas::where('id_guru_wali', $user->id_guru)->first();
        $payload = $this->buildReportPayload($request, $kelas, 'walikelas');
        $slug = $kelas ? strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $kelas->nama_kelas)) : 'kelas';
        return $this->streamCsv($payload['students'], "laporan-giapapp-{$slug}.csv");
    }

    private function buildReportPayload(Request $request, ?Clas $fixedKelas, string $mode): array
    {
        $shiftFilter = strtoupper(trim((string) $request->query('shift', '')));
        $kelasFilter = $fixedKelas ? $fixedKelas->id_kelas : $request->query('id_kelas');
        $search = trim((string) $request->query('search', ''));

        $classes = Clas::where('is_active', true)->orderBy('nama_kelas')->get(['id_kelas', 'nama_kelas', 'shift_operasional']);

        if ($mode === 'walikelas' && ! $fixedKelas) {
            return [
                'mode'              => $mode,
                'kelas'             => null,
                'classes'           => [],
                'categories'        => self::CATEGORIES,
                'filters'           => ['shift' => '', 'id_kelas' => '', 'search' => ''],
                'summary'           => ['total_siswa' => 0, 'siswa_aktif_giap' => 0, 'total_sesi' => 0, 'total_lulus' => 0, 'rata_skor' => 0, 'total_pelanggaran' => 0],
                'categoryBreakdown' => [],
                'shiftBreakdown'    => [],
                'classBreakdown'    => [],
                'dailyActivity'     => [],
                'highlights'        => ['top_students' => [], 'inactive_count' => 0, 'flagged_students' => []],
                'students'          => [],
                'recentSessions'    => [],
            ];
        }

        $studentQuery = Student::with('clas:id_kelas,nama_kelas,shift_operasional')
            ->orderBy('nama_siswa');

        if (! empty($kelasFilter)) {
            $studentQuery->where('id_kelas', (int) $kelasFilter);
        } elseif (in_array($shiftFilter, ['PAGI', 'SIANG'], true)) {
            $studentQuery->whereHas('clas', fn ($q) => $q->where('shift_operasional', $shiftFilter));
        }

        if ($search !== '') {
            $studentQuery->where(function ($q) use ($search) {
                $q->where('nama_siswa', 'like', "%{$search}%")
                  ->orWhere('nis', 'like', "%{$search}%");
            });
        }

        $studentsRaw = $studentQuery->get();
        $studentIds = $studentsRaw->pluck('id_siswa');

        $progressGrouped = StudentPracticeProgress::whereIn('id_siswa', $studentIds)
            ->get()
            ->groupBy('id_siswa');

        $sessionsAll = StudentPracticeSession::whereIn('id_siswa', $studentIds)
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->get();

        $sessionsGrouped = $sessionsAll->groupBy('id_siswa');

        $siswaAktifGiap = 0;
        $totalSesiAll = 0;
        $totalLulusAll = 0;
        $totalPelanggaranAll = 0;
        $sumSkorAll = 0;
        $countSkorAll = 0;

        $students = $studentsRaw->map(function (Student $st) use (
            $progressGrouped,
            $sessionsGrouped,
            &$siswaAktifGiap,
            &$totalSesiAll,
            &$totalLulusAll,
            &$totalPelanggaranAll,
            &$sumSkorAll,
            &$countSkorAll
        ) {
            $stProg = ($progressGrouped->get($st->id_siswa) ?? collect())->keyBy('kategori_slug');
            $stSess = $sessionsGrouped->get($st->id_siswa) ?? collect();

            $levels = [];
            foreach (self::CATEGORIES as $cat) {
                $p = $stProg->get($cat['slug']);
                $levels[$cat['slug']] = [
                    'current_level'        => $p ? (int) $p->current_level : 1,
                    'highest_passed_level' => $p ? (int) $p->highest_passed_level : 0,
                    'total_sesi'           => $p ? (int) $p->total_sesi : 0,
                    'total_lulus'          => $p ? (int) $p->total_lulus : 0,
                    'last_skor'            => $p?->last_skor,
                ];
            }

            $totalSesi = $stSess->count();
            $totalLulus = $stSess->where('status', 'LULUS')->count();
            $totalPelanggaran = (int) $stSess->sum('pelanggaran_count');
            $rataSkor = $totalSesi > 0 ? round((float) $stSess->avg('skor'), 1) : null;

            if ($totalSesi > 0) {
                $siswaAktifGiap++;
                $sumSkorAll += (float) $stSess->sum('skor');
                $countSkorAll += $totalSesi;
            }
            $totalSesiAll += $totalSesi;
            $totalLulusAll += $totalLulus;
            $totalPelanggaranAll += $totalPelanggaran;

            return [
                'id_siswa'          => $st->id_siswa,
                'nis'               => $st->nis,
                'nama'              => $st->nama_siswa,
                'nama_kelas'        => $st->clas?->nama_kelas ?? '-',
                'shift'             => $st->clas?->shift_operasional ?? 'PAGI',
                'total_sesi'        => $totalSesi,
                'total_lulus'       => $totalLulus,
                'rata_skor'         => $rataSkor,
                'total_pelanggaran' => $totalPelanggaran,
                'levels'            => $levels,
                'riwayat'           => $stSess->take(15)->map(fn ($s) => [
                    'id'                => $s->id,
                    'tanggal'           => optional($s->tanggal)->format('Y-m-d'),
                    'kategori_nama'     => $s->kategori_nama,
                    'level_angka'       => (int) $s->level_angka,
                    'status'            => $s->status,
                    'jumlah_benar'      => (int) $s->jumlah_benar,
                    'jumlah_soal'       => (int) $s->jumlah_soal,
                    'skor'              => (float) $s->skor,
                    'pelanggaran_count' => (int) $s->pelanggaran_count,
                    'sprint_summary'    => $s->sprint_summary_json,
                ])->values(),
            ];
        })->values();

        $studentLookup = $studentsRaw->keyBy('id_siswa');
        $recentSessions = $sessionsAll->take(30)->map(function ($s) use ($studentLookup) {
            $st = $studentLookup->get($s->id_siswa);
            return [
                'id'                => $s->id,
                'tanggal'           => optional($s->tanggal)->format('Y-m-d'),
                'nis'               => $s->nis,
                'nama_siswa'        => $st?->nama_siswa ?? $s->nis,
                'nama_kelas'        => $st?->clas?->nama_kelas ?? '-',
                'shift'             => $s->shift ?? $st?->clas?->shift_operasional ?? 'PAGI',
                'kategori_nama'     => $s->kategori_nama,
                'level_angka'       => (int) $s->level_angka,
                'status'            => $s->status,
                'jumlah_benar'      => (int) $s->jumlah_benar,
                'jumlah_soal'       => (int) $s->jumlah_soal,
                'skor'              => (float) $s->skor,
                'pelanggaran_count' => (int) $s->pelanggaran_count,
                'sprint_summary'    => $s->sprint_summary_json,
            ];
        })->values();

        // 1. Rekap progres per Kategori (5 kategori)
        $categoryBreakdown = collect(self::CATEGORIES)->map(function ($cat) use ($students, $sessionsAll) {
            $slug = $cat['slug'];
            $catSessions = $sessionsAll->where('kategori_slug', $slug);
            $totalSesiCat = $catSessions->count();
            $totalLulusCat = $catSessions->where('status', 'LULUS')->count();
            $rataSkorCat = $totalSesiCat > 0 ? round((float) $catSessions->avg('skor'), 1) : 0;

            $dist = ['L1' => 0, 'L2' => 0, 'L3' => 0, 'L4_plus' => 0];
            $levelSum = 0;
            $levelMax = 1;
            $siswaBerlatih = 0;
            $siswaNaikLevel = 0;

            foreach ($students as $st) {
                $lvData = $st['levels'][$slug] ?? null;
                $curLv = (int) ($lvData['current_level'] ?? 1);
                $highPassed = (int) ($lvData['highest_passed_level'] ?? 0);
                $stSesi = (int) ($lvData['total_sesi'] ?? 0);

                if ($stSesi > 0) {
                    $siswaBerlatih++;
                }
                if ($highPassed >= 1 || $curLv >= 2) {
                    $siswaNaikLevel++;
                }
                if ($curLv > $levelMax) {
                    $levelMax = $curLv;
                }
                $levelSum += $curLv;

                if ($curLv <= 1) {
                    $dist['L1']++;
                } elseif ($curLv === 2) {
                    $dist['L2']++;
                } elseif ($curLv === 3) {
                    $dist['L3']++;
                } else {
                    $dist['L4_plus']++;
                }
            }

            $totalSiswaCount = $students->count();

            return [
                'slug'             => $slug,
                'nama'             => $cat['nama'],
                'siswa_berlatih'   => $siswaBerlatih,
                'siswa_naik_level' => $siswaNaikLevel,
                'partisipasi_pct'  => $totalSiswaCount > 0 ? (int) round(($siswaBerlatih / $totalSiswaCount) * 100) : 0,
                'avg_level'        => $totalSiswaCount > 0 ? round($levelSum / $totalSiswaCount, 1) : 1.0,
                'max_level'        => $levelMax,
                'total_sesi'       => $totalSesiCat,
                'total_lulus'      => $totalLulusCat,
                'pass_rate'        => $totalSesiCat > 0 ? (int) round(($totalLulusCat / $totalSesiCat) * 100) : 0,
                'rata_skor'        => $rataSkorCat,
                'distribution'     => $dist,
            ];
        })->values();

        // 2. Perbandingan Shift & Rekap per Kelas (Admin view)
        $shiftBreakdown = [];
        $classBreakdown = [];
        if ($mode === 'admin') {
            $shiftBreakdown = collect(['PAGI', 'SIANG'])->map(function ($shift) use ($students) {
                $group = $students->where('shift', $shift);
                $total = $group->count();
                $aktif = $group->where('total_sesi', '>', 0)->count();
                $sesi = (int) $group->sum('total_sesi');
                $lulus = (int) $group->sum('total_lulus');
                $pelanggaran = (int) $group->sum('total_pelanggaran');
                $scored = $group->filter(fn ($st) => $st['rata_skor'] !== null);
                $rataSkor = $scored->count() > 0 ? round((float) $scored->avg('rata_skor'), 1) : 0;

                return [
                    'shift'             => $shift,
                    'total_siswa'       => $total,
                    'siswa_aktif'       => $aktif,
                    'partisipasi_pct'   => $total > 0 ? (int) round(($aktif / $total) * 100) : 0,
                    'total_sesi'        => $sesi,
                    'total_lulus'       => $lulus,
                    'pass_rate'         => $sesi > 0 ? (int) round(($lulus / $sesi) * 100) : 0,
                    'rata_skor'         => $rataSkor,
                    'total_pelanggaran' => $pelanggaran,
                ];
            })->values();

            $classMapById = [];
            foreach ($studentsRaw as $stRaw) {
                $clsId = (int) $stRaw->id_kelas;
                $classMapById[$stRaw->id_siswa] = $clsId;
            }

            $studentsWithClass = $students->map(function ($st) use ($classMapById) {
                $st['id_kelas'] = $classMapById[$st['id_siswa']] ?? 0;
                return $st;
            });

            $classBreakdown = $studentsWithClass
                ->groupBy('id_kelas')
                ->map(function ($group, $clsId) {
                    $first = $group->first();
                    $total = $group->count();
                    $aktif = $group->where('total_sesi', '>', 0)->count();
                    $sesi = (int) $group->sum('total_sesi');
                    $lulus = (int) $group->sum('total_lulus');
                    $pelanggaran = (int) $group->sum('total_pelanggaran');
                    $scored = $group->filter(fn ($st) => $st['rata_skor'] !== null);
                    $rataSkor = $scored->count() > 0 ? round((float) $scored->avg('rata_skor'), 1) : 0;

                    $levelVals = [];
                    foreach ($group as $st) {
                        foreach (self::CATEGORIES as $cat) {
                            $levelVals[] = (int) ($st['levels'][$cat['slug']]['current_level'] ?? 1);
                        }
                    }
                    $avgLevel = count($levelVals) > 0 ? round(array_sum($levelVals) / count($levelVals), 1) : 1.0;

                    return [
                        'id_kelas'          => (int) $clsId,
                        'nama_kelas'        => $first['nama_kelas'] ?? '-',
                        'shift'             => $first['shift'] ?? 'PAGI',
                        'total_siswa'       => $total,
                        'siswa_aktif'       => $aktif,
                        'partisipasi_pct'   => $total > 0 ? (int) round(($aktif / $total) * 100) : 0,
                        'total_sesi'        => $sesi,
                        'total_lulus'       => $lulus,
                        'pass_rate'         => $sesi > 0 ? (int) round(($lulus / $sesi) * 100) : 0,
                        'rata_skor'         => $rataSkor,
                        'avg_level'         => $avgLevel,
                        'total_pelanggaran' => $pelanggaran,
                    ];
                })
                ->sortByDesc('total_sesi')
                ->values();
        }

        // 3. Tren Aktivitas 14 Hari Terakhir
        $sessionsByDate = $sessionsAll->groupBy(fn ($s) => optional($s->tanggal)->format('Y-m-d'));
        $dailyActivity = collect(range(13, 0))->map(function ($daysAgo) use ($sessionsByDate) {
            $dateObj = now()->subDays($daysAgo);
            $key = $dateObj->format('Y-m-d');
            $daySess = $sessionsByDate->get($key, collect());
            $totalDay = $daySess->count();
            $lulusDay = $daySess->where('status', 'LULUS')->count();

            return [
                'tanggal'    => $key,
                'label'      => $dateObj->translatedFormat('d M'),
                'total_sesi' => $totalDay,
                'total_lulus'=> $lulusDay,
                'rata_skor'  => $totalDay > 0 ? round((float) $daySess->avg('skor'), 1) : 0,
            ];
        })->values();

        // 4. Sorotan Siswa (Top Konsisten & Perlu Perhatian)
        $topStudents = $students
            ->filter(fn ($st) => $st['total_sesi'] > 0)
            ->sortByDesc(fn ($st) => ($st['total_lulus'] * 1000) + ($st['rata_skor'] ?? 0))
            ->take(5)
            ->values();

        $flaggedStudents = $students
            ->filter(fn ($st) => $st['total_pelanggaran'] > 0)
            ->sortByDesc('total_pelanggaran')
            ->take(5)
            ->values();

        $inactiveCount = $students->where('total_sesi', 0)->count();

        return [
            'mode'              => $mode,
            'kelas'             => $fixedKelas ? [
                'id_kelas'   => $fixedKelas->id_kelas,
                'nama_kelas' => $fixedKelas->nama_kelas,
                'shift'      => $fixedKelas->shift_operasional,
            ] : null,
            'classes'           => $classes,
            'categories'        => self::CATEGORIES,
            'filters'           => [
                'shift'    => $shiftFilter,
                'id_kelas' => $kelasFilter ? (string) $kelasFilter : '',
                'search'   => $search,
            ],
            'summary'           => [
                'total_siswa'       => $students->count(),
                'siswa_aktif_giap'  => $siswaAktifGiap,
                'total_sesi'        => $totalSesiAll,
                'total_lulus'       => $totalLulusAll,
                'rata_skor'         => $countSkorAll > 0 ? round($sumSkorAll / $countSkorAll, 1) : 0,
                'total_pelanggaran' => $totalPelanggaranAll,
            ],
            'categoryBreakdown' => $categoryBreakdown,
            'shiftBreakdown'    => $shiftBreakdown,
            'classBreakdown'    => $classBreakdown,
            'dailyActivity'     => $dailyActivity,
            'highlights'        => [
                'top_students'     => $topStudents,
                'flagged_students' => $flaggedStudents,
                'inactive_count'   => $inactiveCount,
            ],
            'students'          => $students,
            'recentSessions'    => $recentSessions,
        ];
    }

    private function streamCsv($students, string $filename)
    {
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($students) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, [
                'NIS', 'Nama Siswa', 'Kelas', 'Shift',
                'Level Literasi', 'Level Numerasi', 'Level Lit. Digital', 'Level Pemecahan Masalah', 'Level Logika',
                'Total Sesi', 'Total Lulus', 'Rata-Rata Skor', 'Pelanggaran Anti-Curang'
            ]);

            foreach ($students as $st) {
                $lv = $st['levels'];
                fputcsv($out, [
                    $st['nis'],
                    $st['nama'],
                    $st['nama_kelas'],
                    $st['shift'],
                    'L' . ($lv['literasi']['current_level'] ?? 1),
                    'L' . ($lv['numerasi']['current_level'] ?? 1),
                    'L' . ($lv['literasi-digital']['current_level'] ?? 1),
                    'L' . ($lv['pemecahan-masalah']['current_level'] ?? 1),
                    'L' . ($lv['logika-penalaran']['current_level'] ?? 1),
                    $st['total_sesi'],
                    $st['total_lulus'],
                    $st['rata_skor'] ?? '-',
                    $st['total_pelanggaran'],
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }
}
