<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassSubject;
use App\Models\KbmSession;
use App\Models\Student;
use App\Services\HybridStorageService;
use App\Models\Teacher;

class AssignmentController extends Controller
{
    /**
     * Izinkan guru pengampu sesi (terjadwal/aktual) maupun guru lain yang tercatat mengampu
     * pasangan kelas + mapel yang sama di class_subjects (multi-guru produktif).
     */
    private function canAccessSession($user, KbmSession $session): bool
    {
        $idGuru = (int) ($user->id_guru ?? 0);
        if ($idGuru <= 0) {
            return false;
        }

        if ((int) $session->id_guru_aktual === $idGuru || (int) $session->id_guru_terjadwal === $idGuru) {
            return true;
        }

        return ClassSubject::where('id_kelas', $session->id_kelas)
            ->where('id_mapel', $session->id_mapel)
            ->where('id_guru_mutlak', $idGuru)
            ->exists();
    }

    // Guru: Daftar tugas di sesi KBM
    public function index($sessionId)
    {
        $user = Auth::user();
        $session = KbmSession::with(['clas', 'subject'])->findOrFail($sessionId);

        if (!$this->canAccessSession($user, $session)) {
            abort(403);
        }

        $assignments = Assignment::withCount(['submissions as submitted_count' => fn($q) => $q->where('status', '!=', 'DITOLAK')])
            ->withCount(['submissions as graded_count' => fn($q) => $q->where('status', 'DINILAI')])
            ->where('id_kbm_session', $sessionId)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($a) {
                return array_merge($a->toArray(), [
                    'submitted_count' => $a->submitted_count,
                    'graded_count' => $a->graded_count,
                    'submission_stats' => $a->submission_stats,
                ]);
            });

        return Inertia::render('Guru/SesiKBM/Assignments/Index', [
            'session' => $session,
            'assignments' => $assignments,
        ]);
    }

    // Guru: Buat tugas baru
    public function store(Request $request, $sessionId)
    {
        $user = Auth::user();
        $session = KbmSession::findOrFail($sessionId);

        if (!$this->canAccessSession($user, $session)) {
            abort(403);
        }

        $validator = Validator::make($request->all(), [
            'judul' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'tipe' => 'required|in:HARIAN,PROJECT',
            'deadline' => 'required|date|after:now',
            'max_file_mb' => 'nullable|integer|min:1|max:100',
            'allowed_ext' => 'nullable|array',
            'allowed_ext.*' => 'string',
            'status' => 'required|in:DRAFT,AKTIF',
            'auto_copy_same_grade' => 'nullable|boolean',
        ]);

        $data = $validator->validated();
        $autoCopy = array_key_exists('auto_copy_same_grade', $data) ? (bool) $data['auto_copy_same_grade'] : true;
        unset($data['auto_copy_same_grade']);

        $data['id_mapel'] = $session->id_mapel;
        $data['id_guru'] = $user->id_guru;
        $data['max_file_mb'] = $data['max_file_mb'] ?? 20;
        $data['allowed_ext'] = $data['allowed_ext'] ?? ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'xlsx', 'zip'];

        $primaryData = array_merge($data, [
            'id_kbm_session' => $sessionId,
            'id_kelas' => $session->id_kelas,
        ]);
        Assignment::create($primaryData);

        $copiedCount = 0;
        if ($autoCopy) {
            $siblings = app(\App\Services\CpTpLearningService::class)->getSameGradeSiblingClassIds(
                (int) $user->id_guru,
                (int) $session->id_kelas,
                (int) $session->id_mapel
            );
            foreach ($siblings as $siblingClassId) {
                Assignment::create(array_merge($data, [
                    'id_kbm_session' => null,
                    'id_kelas' => $siblingClassId,
                ]));
                $copiedCount++;
            }
        }

        $msg = $copiedCount > 0
            ? "Tugas berhasil dibuat & otomatis disalin ke {$copiedCount} kelas sejajar (grade & mapel sama)."
            : 'Tugas berhasil dibuat.';

        return redirect()->back()->with('message', $msg);
    }

    // Guru: Detail tugas + daftar pengumpulan
    public function show($sessionId, $assignmentId)
    {
        $user = Auth::user();
        $session = KbmSession::with(['clas', 'subject'])->findOrFail($sessionId);
        $assignment = Assignment::with(['submissions.student', 'submissions.grader'])
            ->where('id_kbm_session', $sessionId)
            ->findOrFail($assignmentId);

        if ((int) $assignment->id_guru !== (int) $user->id_guru && !$this->canAccessSession($user, $session)) {
            abort(403);
        }

        // Ambil semua siswa di kelas
        $students = Student::where('id_kelas', $session->id_kelas)
            ->orderBy('nama_siswa')
            ->get();

        // Gabungkan dengan submission
        $submissionsMap = $assignment->submissions->keyBy('id_siswa');
        $studentsWithSubmission = $students->map(function ($s) use ($submissionsMap) {
            $sub = $submissionsMap->get($s->id_siswa);
            return [
                'id' => $s->id_siswa,
                'nama' => $s->nama_siswa,
                'nis' => $s->nis,
                'submission' => $sub ? [
                    'id_pengumpulan' => $sub->id_pengumpulan,
                    'file_path' => HybridStorageService::url($sub->file_path),
                    'file_name' => $sub->file_name,
                    'file_type' => $sub->file_type,
                    'file_size' => $sub->file_size,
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

        return Inertia::render('Guru/SesiKBM/Assignments/Show', [
            'session' => $session,
            'assignment' => $assignment,
            'students' => $studentsWithSubmission,
            'stats' => $stats,
        ]);
    }

    // Guru: Update tugas
    public function update(Request $request, $sessionId, $assignmentId)
    {
        $user = Auth::user();
        $session = KbmSession::findOrFail($sessionId);
        $assignment = Assignment::where('id_kbm_session', $sessionId)->findOrFail($assignmentId);

        if ((int) $assignment->id_guru !== (int) $user->id_guru && !$this->canAccessSession($user, $session)) {
            abort(403);
        }

        $validator = Validator::make($request->all(), [
            'judul' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'tipe' => 'required|in:HARIAN,PROJECT',
            'deadline' => 'required|date|after:now',
            'max_file_mb' => 'nullable|integer|min:1|max:100',
            'allowed_ext' => 'nullable|array',
            'allowed_ext.*' => 'string',
            'status' => 'required|in:DRAFT,AKTIF,SELESAI,DITUTUP',
        ]);

        $assignment->update($validator->validated());

        return redirect()->back()->with('message', 'Tugas berhasil diperbarui.');
    }

    // Guru: Hapus tugas
    public function destroy($sessionId, $assignmentId)
    {
        $user = Auth::user();
        $session = KbmSession::findOrFail($sessionId);
        $assignment = Assignment::where('id_kbm_session', $sessionId)->findOrFail($assignmentId);

        if ((int) $assignment->id_guru !== (int) $user->id_guru && !$this->canAccessSession($user, $session)) {
            abort(403);
        }

        // Hapus file submission fisik
        foreach ($assignment->submissions as $sub) {
            HybridStorageService::delete($sub->file_path);
        }

        $assignment->delete();

        return redirect()->back()->with('message', 'Tugas berhasil dihapus.');
    }

    // Guru: Toggle status (AKTIF <-> DITUTUP)
    public function toggleStatus(Request $request, $sessionId, $assignmentId)
    {
        $user = Auth::user();
        $session = KbmSession::findOrFail($sessionId);
        $assignment = Assignment::where('id_kbm_session', $sessionId)->findOrFail($assignmentId);

        if ((int) $assignment->id_guru !== (int) $user->id_guru && !$this->canAccessSession($user, $session)) {
            abort(403);
        }

        $newStatus = $assignment->status === 'AKTIF' ? 'DITUTUP' : 'AKTIF';
        $assignment->status = $newStatus;
        $assignment->save();

        return redirect()->back()->with('message', "Status tugas diubah menjadi {$newStatus}.");
    }

    // Guru: Nilai submission
    public function grade(Request $request, $sessionId, $assignmentId, $submissionId)
    {
        $user = Auth::user();
        $session = KbmSession::findOrFail($sessionId);
        $assignment = Assignment::where('id_kbm_session', $sessionId)->findOrFail($assignmentId);
        $submission = AssignmentSubmission::where('id_tugas', $assignmentId)->findOrFail($submissionId);

        if ((int) $assignment->id_guru !== (int) $user->id_guru && !$this->canAccessSession($user, $session)) {
            abort(403);
        }

        $validator = Validator::make($request->all(), [
            'nilai' => 'required|integer|min:0|max:100',
            'feedback' => 'nullable|string',
        ]);

        $submission->update([
            'nilai' => $validator->validated()['nilai'],
            'feedback' => $validator->validated()['feedback'] ?? null,
            'status' => 'DINILAI',
            'graded_at' => now(),
            'graded_by' => $user->id_guru,
        ]);

        // TODO: Broadcast event SubmissionGraded ke siswa
        // event(new SubmissionGraded($submission));

        return redirect()->back()->with('message', 'Nilai berhasil disimpan.');
    }
}