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
                'mode'           => $mode,
                'kelas'          => null,
                'classes'        => [],
                'categories'     => self::CATEGORIES,
                'filters'        => ['shift' => '', 'id_kelas' => '', 'search' => ''],
                'summary'        => ['total_siswa' => 0, 'siswa_aktif_giap' => 0, 'total_sesi' => 0, 'total_lulus' => 0, 'rata_skor' => 0, 'total_pelanggaran' => 0],
                'students'       => [],
                'recentSessions' => [],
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

        return [
            'mode'           => $mode,
            'kelas'          => $fixedKelas ? [
                'id_kelas'   => $fixedKelas->id_kelas,
                'nama_kelas' => $fixedKelas->nama_kelas,
                'shift'      => $fixedKelas->shift_operasional,
            ] : null,
            'classes'        => $classes,
            'categories'     => self::CATEGORIES,
            'filters'        => [
                'shift'    => $shiftFilter,
                'id_kelas' => $kelasFilter ? (string) $kelasFilter : '',
                'search'   => $search,
            ],
            'summary'        => [
                'total_siswa'       => $students->count(),
                'siswa_aktif_giap'  => $siswaAktifGiap,
                'total_sesi'        => $totalSesiAll,
                'total_lulus'       => $totalLulusAll,
                'rata_skor'         => $countSkorAll > 0 ? round($sumSkorAll / $countSkorAll, 1) : 0,
                'total_pelanggaran' => $totalPelanggaranAll,
            ],
            'students'       => $students,
            'recentSessions' => $recentSessions,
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
