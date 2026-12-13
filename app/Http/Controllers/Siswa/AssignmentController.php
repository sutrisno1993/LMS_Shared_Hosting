<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionHistory;
use App\Models\ClassSubject;
use App\Models\CpMaterial;
use App\Models\CurriculumCp;
use App\Models\Student;
use App\Services\CpTpLearningService;
use App\Services\GradingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class AssignmentController extends Controller
{
    public function __construct(
        protected CpTpLearningService $cpTpService,
        protected GradingService $gradingService
    ) {}

    protected function formatAssignmentForStudent(Assignment $a, Student $siswa, ?float $effectiveScore = null): array
    {
        $submission = $a->relationLoaded('submissions')
            ? $a->submissions->firstWhere('id_siswa', $siswa->id_siswa)
            : $a->submissions()->where('id_siswa', $siswa->id_siswa)->first();

        $prereq = $this->cpTpService->checkPrerequisite($a, (int) $siswa->id_siswa, (int) $siswa->id_kelas);
        $hasDeadline = $a->has_deadline !== false;
        $allowLateSubmit = $a->allow_late_submit !== false;
        $isOverdue = $hasDeadline && $a->deadline && now()->gt($a->deadline);
        $isDeadlineBlocked = $isOverdue && !$allowLateSubmit;
        $isStudentSubmittableType = in_array($a->bentuk_bukti ?? 'UPLOAD_FILE', ['UPLOAD_FILE', 'TEKS_TAUTAN'], true);

        $canSubmit = $prereq['unlocked']
            && $isStudentSubmittableType
            && $a->status === 'AKTIF'
            && !$isDeadlineBlocked
            && !$submission;

        $canResubmit = $prereq['unlocked']
            && $isStudentSubmittableType
            && $a->status === 'AKTIF'
            && !$isDeadlineBlocked
            && $submission
            && $submission->status === 'DITOLAK';

        return array_merge($a->toArray(), [
            'deadline_mode' => $a->deadline_mode ?? ($hasDeadline ? 'TANGGAL' : 'TANPA_BATAS'),
            'has_deadline' => $hasDeadline,
            'allow_late_submit' => $allowLateSubmit,
            'is_locked' => !$prereq['unlocked'],
            'lock_reason' => $prereq['reason'],
            'via_dispensation' => $prereq['via_dispensation'],
            'is_overdue' => $isOverdue,
            'is_deadline_blocked' => $isDeadlineBlocked,
            'time_remaining' => ($hasDeadline && $a->deadline) ? now()->diffForHumans($a->deadline, true) : null,
            'can_submit' => $canSubmit,
            'can_resubmit' => $canResubmit,
            'my_submission' => $submission ? [
                'id_pengumpulan' => $submission->id_pengumpulan,
                'file_path' => $submission->file_path ? Storage::url($submission->file_path) : null,
                'has_file' => !empty($submission->file_path),
                'file_name' => $submission->file_name,
                'file_type' => $submission->file_type,
                'file_size' => $submission->file_size,
                'file_icon' => $submission->file_icon,
                'is_image' => $submission->isImage(),
                'is_pdf' => $submission->isPdf(),
                'jawaban_teks' => $submission->jawaban_teks,
                'tautan_url' => $submission->tautan_url,
                'catatan' => $submission->catatan,
                'submitted_at' => $submission->submitted_at,
                'first_submitted_at' => $submission->first_submitted_at,
                'attempt_number' => $submission->attempt_number,
                'status' => $submission->status,
                'nilai' => $submission->nilai,
                'nilai_efektif' => $effectiveScore !== null ? round($effectiveScore, 1) : $submission->nilai,
                'is_remedial' => (bool) $submission->is_remedial,
                'nilai_awal' => $submission->nilai_awal,
                'nilai_remedial' => $submission->nilai_remedial,
                'catatan_remedial' => $submission->catatan_remedial,
                'feedback' => $submission->feedback,
                'graded_at' => $submission->graded_at,
                'grader' => $submission->grader?->nama_guru,
            ] : null,
        ]);
    }

    // Siswa: Alur Belajar CP-TP Berurutan & Daftar Tugas Aktif
    public function index(Request $request)
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->findOrFail($user->id_siswa);
        $setting = AppSetting::current();
        $academicYear = $setting->academic_year ?? '2026/2027';
        $semester = $setting->active_semester ?? 'GANJIL';

        $classSubjects = ClassSubject::with(['subject', 'guruMutlak'])
            ->where('id_kelas', $siswa->id_kelas)
            ->get()
            ->filter(fn ($cs) => $cs->subject !== null)
            ->unique('id_mapel')
            ->values();

        $mapelList = $classSubjects->pluck('subject')->values();
        $selectedMapel = $request->filled('id_mapel') ? (int) $request->input('id_mapel') : null;

        // Ambil seluruh tugas yang sudah dipublikasikan untuk kelas siswa ini (DRAFT tidak boleh tampil!)
        $query = Assignment::with(['subject', 'teacher', 'tp.cp', 'mappedTps', 'submissions' => function ($q) use ($siswa) {
            $q->where('id_siswa', $siswa->id_siswa)->with('grader');
        }])
            ->where('id_kelas', $siswa->id_kelas)
            ->whereIn('status', ['AKTIF', 'SELESAI', 'DITUTUP']);

        if ($selectedMapel) {
            $query->where('id_mapel', $selectedMapel);
        }

        $rawAssignments = $query->orderBy('urutan_tp')->orderBy('deadline')->get();
        $assignments = $rawAssignments->map(fn ($a) => $this->formatAssignmentForStudent($a, $siswa))->values();

        // Bangun pohon Alur Belajar CP -> Materi + TP -> Urutan Kegiatan untuk mapel yang diikuti siswa
        $targetSubjects = $selectedMapel
            ? $classSubjects->where('id_mapel', $selectedMapel)->values()
            : $classSubjects;

        $learningPaths = [];
        foreach ($targetSubjects as $cs) {
            $idMapel = (int) $cs->id_mapel;

            $cps = CurriculumCp::with(['materials', 'tps.cpMaterials'])
                ->where('id_mapel', $idMapel)
                ->where('status', 'AKTIF')
                ->where(function ($q) use ($academicYear) {
                    $q->where('academic_year', $academicYear)->orWhereNull('academic_year');
                })
                ->where(function ($q) use ($semester) {
                    $q->where('semester', $semester)->orWhereNull('semester');
                })
                ->orderBy('urutan')
                ->orderBy('id_cp')
                ->get();

            if ($cps->isEmpty() && $assignments->where('id_mapel', $idMapel)->isEmpty()) {
                continue;
            }

            $matrix = $this->gradingService->calculateClassTpMatrix((int) $siswa->id_kelas, $idMapel, $academicYear, $semester);
            $studentTpData = collect($matrix['students'][(int) $siswa->id_siswa]['tps'] ?? [])->keyBy('id_tp');

            $cpItems = $cps->map(function ($cp) use ($assignments, $studentTpData) {
                return [
                    'id_cp' => $cp->id_cp,
                    'kode_cp' => $cp->kode_cp,
                    'judul_cp' => $cp->judul_cp,
                    'deskripsi_cp' => $cp->deskripsi_cp,
                    'fase' => $cp->fase,
                    'materials' => $cp->materials->map(fn ($m) => [
                        'id_cp_material' => $m->id_cp_material,
                        'judul_materi' => $m->judul_materi,
                        'ringkasan' => $m->ringkasan,
                        'tautan_url' => $m->tautan_url,
                        'file_name' => $m->file_name,
                        'has_file' => !empty($m->file_path),
                    ])->values(),
                    'tps' => $cp->tps->map(function ($tp) use ($assignments, $studentTpData) {
                        $tpTasks = $assignments
                            ->where('id_tp', $tp->id_tp)
                            ->where('is_cross_tp', false)
                            ->sortBy('urutan_tp')
                            ->values();

                        $tpSummary = $studentTpData->get($tp->id_tp);

                        return [
                            'id_tp' => $tp->id_tp,
                            'kode_tp' => $tp->kode_tp,
                            'deskripsi_tp' => $tp->deskripsi_tp,
                            'kriteria_ketercapaian' => $tp->kriteria_ketercapaian,
                            'batas_kktp' => $tpSummary['batas_kktp'] ?? $tp->batas_kktp,
                            'nilai_tp' => $tpSummary['nilai'] ?? null,
                            'label_kelengkapan' => $tpSummary['label_kelengkapan'] ?? 'Belum dinilai',
                            'kompetensi_status' => $tpSummary['kompetensi_status'] ?? 'BELUM_CUKUP_BUKTI',
                            'linked_materials' => $tp->cpMaterials->map(fn ($m) => [
                                'id_cp_material' => $m->id_cp_material,
                                'judul_materi' => $m->judul_materi,
                            ])->values(),
                            'tasks' => $tpTasks,
                        ];
                    })->values(),
                ];
            })->values();

            $crossAndStandaloneTasks = $assignments
                ->where('id_mapel', $idMapel)
                ->filter(fn ($a) => empty($a['id_tp']) || !empty($a['is_cross_tp']))
                ->values();

            $learningPaths[] = [
                'id_mapel' => $idMapel,
                'nama_mapel' => $cs->subject->nama_mapel,
                'nama_guru' => $cs->guruMutlak?->nama_guru ?? '-',
                'kkm' => $matrix['kkm'],
                'rata_tp_mapel' => $matrix['students'][(int) $siswa->id_siswa]['rata_tp'] ?? null,
                'label_status_mapel' => $matrix['students'][(int) $siswa->id_siswa]['label_status_mapel'] ?? 'Belum dinilai',
                'cps' => $cpItems,
                'other_tasks' => $crossAndStandaloneTasks,
            ];
        }

        return Inertia::render('Siswa/Tugas/Index', [
            'assignments' => $assignments,
            'learningPaths' => $learningPaths,
            'mapelList' => $mapelList,
            'selectedMapel' => $selectedMapel,
        ]);
    }

    // Siswa: Detail tugas + pemeriksaan prasyarat urutan dari server
    public function show(Request $request, $assignmentId)
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->findOrFail($user->id_siswa);

        $assignment = Assignment::with(['subject', 'teacher', 'kbmSession.clas', 'tp.cp.materials', 'mappedTps', 'submissions' => function ($q) use ($siswa) {
            $q->where('id_siswa', $siswa->id_siswa)->with('grader');
        }])
            ->where('id_kelas', $siswa->id_kelas)
            ->where('status', '!=', 'DRAFT')
            ->findOrFail($assignmentId);

        $formatted = $this->formatAssignmentForStudent($assignment, $siswa);

        // Detail tugas terkunci tidak boleh bocor melalui browser, JSON, maupun kunjungan Inertia.
        if ($formatted['is_locked']) {
            abort(403, $formatted['lock_reason'] ?? 'Tugas ini masih terkunci oleh prasyarat urutan.');
        }

        return Inertia::render('Siswa/Tugas/Show', [
            'assignment' => $formatted,
        ]);
    }

    // Siswa: Submit/Resubmit tugas dengan pemeriksaan prasyarat ketat & transaksi anti-duplikat
    public function submit(Request $request, $assignmentId)
    {
        $user = Auth::user();
        $siswa = Student::with('clas')->findOrFail($user->id_siswa);

        $assignment = Assignment::where('id_kelas', $siswa->id_kelas)
            ->where('status', '!=', 'DRAFT')
            ->findOrFail($assignmentId);

        // 1. Pemeriksaan prasyarat urutan dari server (anti-bypass URL/API)
        $prereq = $this->cpTpService->checkPrerequisite($assignment, (int) $siswa->id_siswa, (int) $siswa->id_kelas);
        if (!$prereq['unlocked']) {
            return $this->errorResponse($request, $prereq['reason'] ?? 'Tugas sebelumnya belum dikumpulkan.', 422);
        }

        // 2. Pemeriksaan status publikasi & deadline
        if ($assignment->status !== 'AKTIF') {
            return $this->errorResponse($request, 'Tugas tidak dalam status AKTIF untuk menerima pengumpulan.', 422);
        }

        $hasDeadline = $assignment->has_deadline !== false;
        $allowLateSubmit = $assignment->allow_late_submit !== false;
        if ($hasDeadline && $assignment->deadline && now()->gt($assignment->deadline) && !$allowLateSubmit) {
            return $this->errorResponse($request, 'Batas waktu (deadline) pengumpulan sudah lewat dan tugas ini dikunci otomatis.', 422);
        }

        // 3. Cegah siswa mencentang/mengirim mandiri kegiatan yang wajib disahkan guru (Praktik/Tes Tulis/Ujian Live)
        $bentukBukti = $assignment->bentuk_bukti ?? 'UPLOAD_FILE';
        if (!in_array($bentukBukti, ['UPLOAD_FILE', 'TEKS_TAUTAN'], true)) {
            return $this->errorResponse($request, 'Kegiatan ini disahkan dan dinilai langsung oleh guru.', 422);
        }

        $maxMb = max(1, (int) ($assignment->max_file_mb ?: 20));
        $safeMimeTypes = [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'zip' => ['application/zip', 'application/x-zip-compressed'],
        ];
        $configuredExt = is_array($assignment->allowed_ext) ? $assignment->allowed_ext : CpTpLearningService::DEFAULT_ALLOWED_EXT;
        $allowedExt = array_values(array_unique(array_filter(
            array_map(fn ($ext) => strtolower(trim((string) $ext)), $configuredExt),
            fn ($ext) => array_key_exists($ext, $safeMimeTypes)
        )));

        // 4. Validasi server-side yang benar-benar dieksekusi ($validator->validate()!)
        if ($bentukBukti === 'TEKS_TAUTAN') {
            $validator = Validator::make($request->all(), [
                'jawaban_teks' => 'nullable|string|max:5000',
                'tautan_url' => 'nullable|url|max:500',
                'file' => 'nullable|file|max:' . ($maxMb * 1024),
                'catatan' => 'nullable|string|max:500',
            ]);
            $validated = $validator->validate();

            if (empty(trim((string) ($validated['jawaban_teks'] ?? ''))) && empty($validated['tautan_url']) && !$request->hasFile('file')) {
                return $this->errorResponse($request, 'Isi jawaban teks, tautan URL, atau lampirkan berkas terlebih dahulu.', 422);
            }
        } else {
            $validator = Validator::make($request->all(), [
                'file' => 'required|file|max:' . ($maxMb * 1024),
                'catatan' => 'nullable|string|max:500',
            ], [
                'file.required' => 'Silakan pilih berkas tugas sebelum mengirim.',
                'file.max' => "Ukuran berkas melebihi batas maksimal {$maxMb}MB.",
            ]);
            $validated = $validator->validate();
        }

        $file = $request->file('file');
        $storedPath = '';
        $fileName = 'Jawaban Teks / Tautan';
        $fileType = 'text/plain';
        $fileSize = 0;

        if ($file) {
            $extension = strtolower((string) $file->getClientOriginalExtension());
            if ($extension === '' || !in_array($extension, $allowedExt, true)) {
                return $this->errorResponse($request, 'Ekstensi berkas tidak diizinkan. Diizinkan: ' . implode(', ', $allowedExt), 422);
            }
            $detectedMime = strtolower((string) ($file->getMimeType() ?: 'application/octet-stream'));
            if (!in_array($detectedMime, $safeMimeTypes[$extension], true)) {
                return $this->errorResponse($request, 'Tipe isi berkas tidak sesuai dengan ekstensi yang diizinkan.', 422);
            }
            $storedPath = $file->store('tugas/' . $assignment->id_tugas, 'public');
            $fileName = $file->getClientOriginalName();
            $fileType = $file->getClientMimeType() ?: ($file->getMimeType() ?: 'application/octet-stream');
            $fileSize = (int) $file->getSize();
        }

        // 5. Transaksi & penguncian baris untuk mencegah duplikasi klik paralel
        try {
            DB::transaction(function () use ($assignment, $siswa, $user, $request, $validated, $storedPath, $fileName, $fileType, $fileSize, $hasDeadline) {
                $existingSubmission = AssignmentSubmission::where('id_tugas', $assignment->id_tugas)
                    ->where('id_siswa', $siswa->id_siswa)
                    ->lockForUpdate()
                    ->first();

                if ($existingSubmission && $existingSubmission->status !== 'DITOLAK') {
                    throw new \RuntimeException('ALREADY_SUBMITTED');
                }

                $now = now();
                $isLate = $hasDeadline && $assignment->deadline && $now->gt($assignment->deadline);

                if ($existingSubmission) {
                    if ($storedPath !== '' && $existingSubmission->file_path && Storage::disk('public')->exists($existingSubmission->file_path)) {
                        Storage::disk('public')->delete($existingSubmission->file_path);
                    }

                    $existingSubmission->update([
                        'file_path' => $storedPath !== '' ? $storedPath : $existingSubmission->file_path,
                        'file_name' => $storedPath !== '' ? $fileName : $existingSubmission->file_name,
                        'file_type' => $storedPath !== '' ? $fileType : $existingSubmission->file_type,
                        'file_size' => $storedPath !== '' ? $fileSize : $existingSubmission->file_size,
                        'jawaban_teks' => $validated['jawaban_teks'] ?? $existingSubmission->jawaban_teks,
                        'tautan_url' => $validated['tautan_url'] ?? $existingSubmission->tautan_url,
                        'catatan' => $request->input('catatan'),
                        'submitted_at' => $now,
                        'first_submitted_at' => $existingSubmission->first_submitted_at ?? $now,
                        'attempt_number' => ((int) $existingSubmission->attempt_number) + 1,
                        'is_late' => $isLate,
                        'status' => 'TERKIRIM',
                    ]);

                    AssignmentSubmissionHistory::create([
                        'id_pengumpulan' => $existingSubmission->id_pengumpulan,
                        'id_tugas' => $assignment->id_tugas,
                        'id_siswa' => $siswa->id_siswa,
                        'event_type' => 'RESUBMIT',
                        'nilai_lama' => $existingSubmission->nilai,
                        'nilai_baru' => $existingSubmission->nilai,
                        'status_lama' => 'DITOLAK',
                        'status_baru' => 'TERKIRIM',
                        'catatan' => $request->input('catatan') ?: 'Pengumpulan ulang perbaikan',
                        'actor_user_id' => $user->id,
                        'actor_role' => 'STUDENT',
                    ]);
                } else {
                    $sub = AssignmentSubmission::create([
                        'id_tugas' => $assignment->id_tugas,
                        'id_siswa' => $siswa->id_siswa,
                        'file_path' => $storedPath,
                        'file_name' => $fileName,
                        'file_type' => $fileType,
                        'file_size' => $fileSize,
                        'jawaban_teks' => $validated['jawaban_teks'] ?? null,
                        'tautan_url' => $validated['tautan_url'] ?? null,
                        'catatan' => $request->input('catatan'),
                        'submitted_at' => $now,
                        'first_submitted_at' => $now,
                        'attempt_number' => 1,
                        'is_late' => $isLate,
                        'status' => 'TERKIRIM',
                    ]);

                    AssignmentSubmissionHistory::create([
                        'id_pengumpulan' => $sub->id_pengumpulan,
                        'id_tugas' => $assignment->id_tugas,
                        'id_siswa' => $siswa->id_siswa,
                        'event_type' => 'SUBMIT',
                        'status_lama' => null,
                        'status_baru' => 'TERKIRIM',
                        'catatan' => $request->input('catatan') ?: 'Pengumpulan pertama',
                        'actor_user_id' => $user->id,
                        'actor_role' => 'STUDENT',
                    ]);
                }
            });
        } catch (\Throwable $e) {
            if ($storedPath !== '' && Storage::disk('public')->exists($storedPath)) {
                Storage::disk('public')->delete($storedPath);
            }
            if ($e instanceof \RuntimeException && $e->getMessage() === 'ALREADY_SUBMITTED') {
                return $this->errorResponse($request, 'Anda sudah mengumpulkan tugas ini.', 422);
            }
            throw $e;
        }

        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'status' => 'OK',
                'message' => 'Tugas berhasil dikumpulkan.',
            ]);
        }

        return redirect()->route('siswa.tugas.show', $assignment->id_tugas)
            ->with('message', 'Tugas berhasil dikumpulkan. Kegiatan berikutnya pada TP ini telah terbuka bila tersedia.');
    }

    protected function errorResponse(Request $request, string $message, int $status = 422)
    {
        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['message' => $message], $status);
        }

        return back()->with('error', $message);
    }

    // Siswa: Unduh lampiran Materi CP untuk mata pelajaran di kelasnya
    public function downloadCpMaterial($idCpMaterial)
    {
        $user = Auth::user();
        $siswa = Student::findOrFail($user->id_siswa);
        $material = CpMaterial::with('cp')->findOrFail($idCpMaterial);

        $isEnrolledInSubject = ClassSubject::where('id_kelas', $siswa->id_kelas)
            ->where('id_mapel', $material->cp?->id_mapel)
            ->exists();

        if (!$isEnrolledInSubject) {
            abort(403, 'Materi ini bukan untuk mata pelajaran kelas Anda.');
        }

        if (!$material->file_path || !Storage::disk('public')->exists($material->file_path)) {
            abort(404, 'Berkas materi tidak ditemukan.');
        }

        return Storage::disk('public')->download($material->file_path, $material->file_name);
    }

    // Siswa: Riwayat semua tugas yang pernah dikumpulkan
    public function riwayat()
    {
        $user = Auth::user();
        $siswa = Student::findOrFail($user->id_siswa);

        $submissions = AssignmentSubmission::with(['assignment.subject', 'assignment.teacher', 'assignment.tp', 'grader'])
            ->where('id_siswa', $siswa->id_siswa)
            ->orderBy('submitted_at', 'desc')
            ->get();

        return Inertia::render('Siswa/Tugas/Riwayat', [
            'submissions' => $submissions,
        ]);
    }
}
