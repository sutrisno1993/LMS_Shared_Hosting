<?php

namespace App\Http\Controllers\WaliKelas;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Student;
use App\Models\ClassSubject;
use App\Models\Subject;
use App\Models\Teacher;

class AssignmentController extends Controller
{
    // Wali Kelas: Rekap tugas semua mapel di kelas perwalian
    public function index(Request $request)
    {
        $user = Auth::user();
        $waliKelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first();

        if (!$waliKelas) {
            abort(403, 'Anda bukan wali kelas.');
        }

        // Ambil semua mapel di kelas ini
        $classSubjects = ClassSubject::with(['subject', 'guruMutlak'])
            ->where('id_kelas', $waliKelas->id_kelas)
            ->get();

        $mapelIds = $classSubjects->pluck('id_mapel')->unique();

        // Query tugas
        $query = Assignment::with(['subject', 'teacher', 'kbmSession'])
            ->where('id_kelas', $waliKelas->id_kelas)
            ->whereIn('id_mapel', $mapelIds)
            ->whereIn('status', ['AKTIF', 'SELESAI', 'DITUTUP']);

        if ($request->filled('id_mapel')) {
            $query->where('id_mapel', $request->id_mapel);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $assignments = $query->orderBy('deadline', 'desc')->get()->map(function ($a) use ($waliKelas) {
            $stats = $a->submission_stats;
            return array_merge($a->toArray(), [
                'submission_stats' => $stats,
                'guru_nama' => $a->teacher?->nama_guru,
            ]);
        });

        // Summary per mapel (gabungkan multi-guru dalam 1 baris per mapel)
        $summaryPerMapel = $classSubjects->groupBy('id_mapel')->map(function ($group) use ($waliKelas) {
            $first = $group->first();
            $guruNames = $group->map(fn ($cs) => $cs->guruMutlak?->nama_guru)
                ->filter()
                ->unique()
                ->implode(', ');

            $mapelAssignments = Assignment::where('id_kelas', $waliKelas->id_kelas)
                ->where('id_mapel', $first->id_mapel)
                ->whereIn('status', ['AKTIF', 'SELESAI', 'DITUTUP'])
                ->get();

            $totalTugas = $mapelAssignments->count();
            $totalSiswa = Student::where('id_kelas', $waliKelas->id_kelas)->count();
            $totalSubmissions = 0;
            $totalGraded = 0;
            $sumNilai = 0;

            foreach ($mapelAssignments as $a) {
                $totalSubmissions += $a->submissions()->where('status', '!=', 'DITOLAK')->count();
                $graded = $a->submissions()->where('status', 'DINILAI')->get();
                $totalGraded += $graded->count();
                $sumNilai += $graded->sum('nilai');
            }

            return [
                'id_mapel' => $first->id_mapel,
                'nama_mapel' => $first->subject?->nama_mapel,
                'guru' => $guruNames ?: '-',
                'total_tugas' => $totalTugas,
                'total_siswa' => $totalSiswa,
                'total_pengumpulan' => $totalSubmissions,
                'persentase_kumpul' => ($totalTugas * $totalSiswa) > 0
                    ? round(($totalSubmissions / ($totalTugas * $totalSiswa)) * 100, 1)
                    : 0,
                'rata_rata_nilai' => $totalGraded > 0 ? round($sumNilai / $totalGraded, 1) : null,
            ];
        })->values();

        return Inertia::render('WaliKelas/Tugas/Index', [
            'kelas' => $waliKelas,
            'assignments' => $assignments,
            'summaryPerMapel' => $summaryPerMapel,
            'mapelList' => $classSubjects->pluck('subject')->filter()->unique('id_mapel')->values(),
            'filters' => $request->only(['id_mapel', 'status']),
        ]);
    }

    // Wali Kelas: Detail tugas (read-only + bisa export)
    public function show($assignmentId)
    {
        $user = Auth::user();
        $waliKelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first();

        if (!$waliKelas) {
            abort(403);
        }

        $assignment = Assignment::with(['subject', 'teacher', 'kbmSession', 'submissions.student', 'submissions.grader'])
            ->where('id_kelas', $waliKelas->id_kelas)
            ->findOrFail($assignmentId);

        $students = Student::where('id_kelas', $waliKelas->id_kelas)
            ->orderBy('nama_siswa')
            ->get();

        $submissionsMap = $assignment->submissions->keyBy('id_siswa');
        $studentsWithSubmission = $students->map(function ($s) use ($submissionsMap) {
            $sub = $submissionsMap->get($s->id_siswa);
            return [
                'id' => $s->id_siswa,
                'nama' => $s->nama_siswa,
                'nis' => $s->nis,
                'submission' => $sub ? [
                    'id_pengumpulan' => $sub->id_pengumpulan,
                    'file_path' => $sub->file_path,
                    'file_name' => $sub->file_name,
                    'file_icon' => $sub->file_icon,
                    'is_image' => $sub->is_image,
                    'is_pdf' => $sub->is_pdf,
                    'catatan' => $sub->catatan,
                    'submitted_at' => $sub->submitted_at,
                    'status' => $sub->status,
                    'nilai' => $sub->nilai,
                    'feedback' => $sub->feedback,
                    'graded_at' => $sub->graded_at,
                    'grader' => $sub->grader?->nama_guru,
                ] : null,
            ];
        });

        $stats = $assignment->submission_stats;

        return Inertia::render('WaliKelas/Tugas/Show', [
            'kelas' => $waliKelas,
            'assignment' => $assignment,
            'students' => $studentsWithSubmission,
            'stats' => $stats,
        ]);
    }

    // Wali Kelas: Export rekap tugas ke Excel
    public function export($assignmentId)
    {
        $user = Auth::user();
        $waliKelas = \App\Models\Clas::where('id_guru_wali', $user->id_guru)->first();

        if (!$waliKelas) {
            abort(403);
        }

        $assignment = Assignment::with(['subject', 'teacher', 'submissions.student', 'submissions.grader'])
            ->where('id_kelas', $waliKelas->id_kelas)
            ->findOrFail($assignmentId);

        // TODO: Implementasi export Excel dengan maatwebsite/excel
        // Sementara return CSV sederhana
        $students = Student::where('id_kelas', $waliKelas->id_kelas)->orderBy('nama_siswa')->get();
        $submissionsMap = $assignment->submissions->keyBy('id_siswa');

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rekap_tugas_' . $assignment->judul . '_' . date('Ymd') . '.csv"',
        ];

        $callback = function () use ($assignment, $students, $submissionsMap) {
            $file = fopen('php://output', 'w');
            // BOM UTF-8
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            // Header
            fputcsv($file, ['No', 'NIS', 'Nama Siswa', 'Status', 'File', 'Tanggal Kumpul', 'Nilai', 'Feedback', 'Dinilai Oleh', 'Tanggal Dinilai']);
            $no = 1;
            foreach ($students as $s) {
                $sub = $submissionsMap->get($s->id_siswa);
                fputcsv($file, [
                    $no++,
                    $s->nis,
                    $s->nama_siswa,
                    $sub?->status ?? 'BELUM KUMPUL',
                    $sub?->file_name ?? '-',
                    $sub?->submitted_at?->format('d/m/Y H:i') ?? '-',
                    $sub?->nilai ?? '-',
                    $sub?->feedback ?? '-',
                    $sub?->grader?->nama_guru ?? '-',
                    $sub?->graded_at?->format('d/m/Y H:i') ?? '-',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}