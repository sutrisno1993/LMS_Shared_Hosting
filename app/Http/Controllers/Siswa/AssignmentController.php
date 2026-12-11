<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Student;
use App\Models\KbmSession;

class AssignmentController extends Controller
{
    // Siswa: Daftar tugas aktif untuk kelas & mapel yang diikuti
    public function index(Request $request)
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->findOrFail($user->id_siswa);

        // Ambil tugas untuk kelas siswa ini
        $query = Assignment::with(['subject', 'teacher'])
            ->where('id_kelas', $siswa->id_kelas)
            ->whereIn('status', ['AKTIF', 'SELESAI'])
            ->where('deadline', '>=', now()->subDays(7)); // tampilkan 7 hari mundur

        // Filter mapel
        if ($request->filled('id_mapel')) {
            $query->where('id_mapel', $request->id_mapel);
        }

        $assignments = $query->orderBy('deadline', 'asc')->get()->map(function ($a) use ($siswa) {
            $submission = $a->submissions()->where('id_siswa', $siswa->id_siswa)->first();
            return array_merge($a->toArray(), [
                'my_submission' => $submission ? [
                    'id_pengumpulan' => $submission->id_pengumpulan,
                    'file_name' => $submission->file_name,
                    'file_icon' => $submission->file_icon,
                    'submitted_at' => $submission->submitted_at,
                    'status' => $submission->status,
                    'nilai' => $submission->nilai,
                    'feedback' => $submission->feedback,
                    'graded_at' => $submission->graded_at,
                ] : null,
                'is_overdue' => now()->gt($a->deadline),
                'time_remaining' => now()->diffForHumans($a->deadline, true),
            ]);
        });

        // Daftar mapel untuk filter
        $mapelList = \App\Models\ClassSubject::with('subject')
            ->where('id_kelas', $siswa->id_kelas)
            ->get()
            ->pluck('subject')
            ->filter()
            ->unique('id_mapel')
            ->values();

        return Inertia::render('Siswa/Tugas/Index', [
            'assignments' => $assignments,
            'mapelList' => $mapelList,
            'selectedMapel' => $request->input('id_mapel'),
        ]);
    }

    // Siswa: Detail tugas + form submit
    public function show($assignmentId)
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->findOrFail($user->id_siswa);

        $assignment = Assignment::with(['subject', 'teacher', 'kbmSession.clas'])
            ->where('id_kelas', $siswa->id_kelas)
            ->findOrFail($assignmentId);

        $submission = $assignment->submissions()->where('id_siswa', $siswa->id_siswa)->first();

        return Inertia::render('Siswa/Tugas/Show', [
            'assignment' => array_merge($assignment->toArray(), [
                'my_submission' => $submission ? [
                    'id_pengumpulan' => $submission->id_pengumpulan,
                    'file_path' => $submission->file_path,
                    'file_name' => $submission->file_name,
                    'file_type' => $submission->file_type,
                    'file_size' => $submission->file_size,
                    'file_icon' => $submission->file_icon,
                    'is_image' => $submission->is_image,
                    'is_pdf' => $submission->is_pdf,
                    'catatan' => $submission->catatan,
                    'submitted_at' => $submission->submitted_at,
                    'status' => $submission->status,
                    'nilai' => $submission->nilai,
                    'feedback' => $submission->feedback,
                    'graded_at' => $submission->graded_at,
                ] : null,
                'is_overdue' => now()->gt($assignment->deadline),
                'can_submit' => $assignment->status === 'AKTIF' && now()->lte($assignment->deadline) && !$submission,
                'can_resubmit' => $assignment->status === 'AKTIF' && now()->lte($assignment->deadline) && $submission && $submission->status === 'DITOLAK',
            ]),
        ]);
    }

    // Siswa: Submit/Resubmit tugas
    public function submit(Request $request, $assignmentId)
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->findOrFail($user->id_siswa);

        $assignment = Assignment::where('id_kelas', $siswa->id_kelas)->findOrFail($assignmentId);

        if ($assignment->status !== 'AKTIF') {
            return back()->with('error', 'Tugas tidak dalam status AKTIF.');
        }

        if (now()->gt($assignment->deadline)) {
            return back()->with('error', 'Deadline sudah lewat.');
        }

        $existingSubmission = $assignment->submissions()->where('id_siswa', $siswa->id_siswa)->first();
        if ($existingSubmission && $existingSubmission->status !== 'DITOLAK') {
            return back()->with('error', 'Anda sudah mengumpulkan tugas ini.');
        }

        $validator = Validator::make($request->all(), [
            'file' => 'required|file|max:' . ($assignment->max_file_mb * 1024),
            'catatan' => 'nullable|string|max:500',
        ]);

        // Validasi ekstensi file
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $allowedExt = $assignment->allowed_ext ?? ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'xlsx', 'zip'];
        if (!in_array($extension, $allowedExt)) {
            return back()->with('error', 'Tipe file tidak diizinkan. Diizinkan: ' . implode(', ', $allowedExt));
        }

        $path = $file->store('tugas/' . $assignmentId, 'public');

        if ($existingSubmission) {
            // Hapus file lama
            if (Storage::disk('public')->exists($existingSubmission->file_path)) {
                Storage::disk('public')->delete($existingSubmission->file_path);
            }
            $existingSubmission->update([
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'catatan' => $request->catatan,
                'submitted_at' => now(),
                'status' => 'TERKIRIM',
                'nilai' => null,
                'feedback' => null,
                'graded_at' => null,
                'graded_by' => null,
            ]);
            $submission = $existingSubmission;
        } else {
            $submission = AssignmentSubmission::create([
                'id_tugas' => $assignmentId,
                'id_siswa' => $siswa->id_siswa,
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'catatan' => $request->catatan,
                'submitted_at' => now(),
                'status' => 'TERKIRIM',
            ]);
        }

        // TODO: Broadcast event SubmissionReceived ke guru
        // event(new SubmissionReceived($submission));

        return redirect()->route('siswa.tugas.show', $assignmentId)
            ->with('message', 'Tugas berhasil dikumpulkan.');
    }

    // Siswa: Riwayat semua tugas yang pernah dikumpulkan
    public function riwayat()
    {
        $user = Auth::user();
        $siswa = Student::findOrFail($user->id_siswa);

        $submissions = AssignmentSubmission::with(['assignment.subject', 'assignment.teacher', 'grader'])
            ->where('id_siswa', $siswa->id_siswa)
            ->orderBy('submitted_at', 'desc')
            ->get();

        return Inertia::render('Siswa/Tugas/Riwayat', [
            'submissions' => $submissions,
        ]);
    }
}