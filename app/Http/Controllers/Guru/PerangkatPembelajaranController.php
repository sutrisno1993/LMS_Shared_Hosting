<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionHistory;
use App\Models\AssignmentUnlockDispensation;
use App\Models\ClassSubject;
use App\Models\CpMaterial;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\QuestionBank;
use App\Models\Student;
use App\Models\SubmissionTpScore;
use App\Models\Timetable;
use App\Models\TpAssessmentSlot;
use App\Services\CpTpAuditService;
use App\Services\CpTpLearningService;
use App\Services\GradingService;
use App\Services\HybridStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PerangkatPembelajaranController extends Controller
{
    public function __construct(
        protected CpTpLearningService $cpTpService,
        protected GradingService $gradingService
    ) {}

    /**
     * Daftar alokasi (Mapel & Kelas) yang sah diampu oleh guru yang sedang login.
     */
    protected function getTeacherAllocations(int $idGuru)
    {
        return ClassSubject::with(['clas', 'subject'])
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->where(function ($query) use ($idGuru) {
                $query->where('id_guru_mutlak', $idGuru)
                    ->orWhereIn(
                        'id_class_subject',
                        Timetable::where('id_guru', $idGuru)->pluck('id_class_subject')
                    );
            })
            ->get()
            ->unique(fn ($cs) => $cs->id_kelas . '-' . $cs->id_mapel)
            ->values();
    }

    protected function assertGlobalCpTpEditable(): void
    {
        if (! AppSetting::current()->isGlobalCpTpOpen()) {
            abort(403, 'Kerangka CP–TP global sedang dikunci atau di luar rentang tanggal penyusunan. Anda tetap dapat mengelola Materi & Tugas kelas Anda.');
        }
    }

    protected function assertTeacherCanAddCp(): void
    {
        if (! AppSetting::current()->canTeacherAddCp()) {
            abort(403, 'Penambahan Elemen CP dari akun guru sedang dikunci oleh Admin Kurikulum.');
        }
    }

    protected function canTeacherModifyCp(CurriculumCp $cp, int $idGuru, int $userId): bool
    {
        $mode = AppSetting::current()->resolveGuruCpEditMode();
        if ($mode === 'LOCKED') {
            return false;
        }
        if ($mode === 'COLLABORATIVE') {
            return true;
        }

        // Mode OWN_ONLY: hanya dapat mengubah/menghapus Elemen CP privat yang dibuatnya sendiri
        $isPrivate = !($cp->is_global ?? true);
        $isCreator = ((int) $cp->id_guru === $idGuru) || ($cp->created_by_user_id && (int) $cp->created_by_user_id === $userId);
        return $isPrivate && $isCreator;
    }

    protected function assertTeachesSubject(int $idGuru, int $idMapel): void
    {
        $teaches = $this->getTeacherAllocations($idGuru)->contains('id_mapel', $idMapel);
        if (!$teaches) {
            abort(403, 'Anda tidak terdaftar mengampu mata pelajaran ini.');
        }
    }

    protected function assertTeachesClassSubject(int $idGuru, int $idKelas, int $idMapel): void
    {
        $teaches = $this->getTeacherAllocations($idGuru)->contains(function ($cs) use ($idKelas, $idMapel) {
            return (int) $cs->id_kelas === (int) $idKelas && (int) $cs->id_mapel === (int) $idMapel;
        });
        if (!$teaches) {
            abort(403, 'Anda tidak mengampu kombinasi kelas dan mata pelajaran tersebut.');
        }
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $idGuru = (int) $user->id_guru;
        $setting = AppSetting::current();

        $allocations = $this->getTeacherAllocations($idGuru);

        $subjects = $allocations
            ->groupBy('id_mapel')
            ->map(function ($group) {
                $first = $group->first();
                return [
                    'id_mapel' => (int) $first->id_mapel,
                    'nama_mapel' => $first->subject?->nama_mapel ?? 'Mapel',
                    'cp_fase_umum' => $first->subject?->cp_fase_umum ?? '',
                    'grup_rapor_produktif' => $first->subject?->grup_rapor_produktif ?? null,
                    'kkm' => (int) ($first->subject?->kkm ?? 75),
                    'classes' => $group->map(fn ($cs) => [
                        'id_kelas' => (int) $cs->id_kelas,
                        'nama_kelas' => $cs->clas?->nama_kelas ?? 'Kelas',
                        'tingkat' => $cs->clas?->tingkat ?? '',
                    ])->sortBy('nama_kelas')->values(),
                ];
            })
            ->values();

        $selectedMapelId = $request->filled('id_mapel')
            ? (int) $request->input('id_mapel')
            : ($subjects->first()['id_mapel'] ?? null);

        $selectedSubjectEntry = $subjects->firstWhere('id_mapel', $selectedMapelId) ?? $subjects->first();
        if ($selectedSubjectEntry) {
            $selectedMapelId = (int) $selectedSubjectEntry['id_mapel'];
        }

        $availableClasses = collect($selectedSubjectEntry['classes'] ?? []);
        $selectedKelasId = $request->filled('id_kelas') && $availableClasses->contains('id_kelas', (int) $request->input('id_kelas'))
            ? (int) $request->input('id_kelas')
            : ($availableClasses->first()['id_kelas'] ?? null);

        $academicYear = $request->input('academic_year', $setting->academic_year ?? '2026/2027');
        $semester = $request->input('semester', $setting->active_semester ?? 'GANJIL');

        $cpsPayload = [];
        $crossTpAssignments = [];
        $tpMatrix = null;
        $questionBanks = [];

        if ($selectedMapelId) {
            $allowedClassIdsForMapel = $availableClasses->pluck('id_kelas')->all();

            $cps = CurriculumCp::with([
                'teacher:id_guru,nama_guru',
                'editorTeacher:id_guru,nama_guru',
                'creatorUser:id,name',
                'editorUser:id,name',
                'materials' => function ($mq) use ($idGuru) {
                    $mq->where(function ($q) use ($idGuru) {
                        $q->where('id_guru', $idGuru)->orWhereNull('id_guru');
                    })->orderBy('urutan')->orderBy('id_cp_material');
                },
                'tps.cpMaterials',
                'tps.slots.assignments' => function ($q) use ($allowedClassIdsForMapel) {
                    $q->whereIn('id_kelas', $allowedClassIdsForMapel)
                        ->withCount([
                            'submissions as submitted_count' => fn ($sq) => $sq->whereNotNull('first_submitted_at'),
                            'submissions as graded_count' => fn ($sq) => $sq->where('status', 'DINILAI')->whereNotNull('nilai'),
                            'submissions as revision_count' => fn ($sq) => $sq->where('status', 'DITOLAK'),
                        ]);
                },
            ])
                ->where('id_mapel', $selectedMapelId)
                ->where('academic_year', $academicYear)
                ->where('semester', $semester)
                ->where(function ($q) use ($idGuru) {
                    $q->where('is_global', true)
                        ->orWhereNull('is_global')
                        ->orWhere('id_guru', $idGuru);
                })
                ->orderBy('urutan')
                ->orderBy('id_cp')
                ->get();

            $cpOwnersMap = $selectedKelasId
                ? \App\Models\CpClassTeacher::with('teacher:id_guru,nama_guru')
                    ->where('id_kelas', $selectedKelasId)
                    ->whereIn('id_cp', $cps->pluck('id_cp'))
                    ->get()
                    ->keyBy('id_cp')
                : collect();

            $cpIdsWithTasks = $selectedKelasId
                ? Assignment::where('assignments.id_kelas', $selectedKelasId)
                    ->where('assignments.id_mapel', $selectedMapelId)
                    ->whereNotNull('assignments.id_tp')
                    ->join('learning_objectives', 'assignments.id_tp', '=', 'learning_objectives.id_tp')
                    ->pluck('learning_objectives.id_cp')
                    ->filter()
                    ->unique()
                    ->all()
                : [];

            $allowGlobal = (bool) $setting->isGlobalCpTpOpen();
            $canAddCp = (bool) $setting->canTeacherAddCp();
            $guruCpEditMode = $setting->resolveGuruCpEditMode();
            $tpProgressMap = $selectedKelasId
                ? $this->cpTpService->getTeacherTpProgressMapForCpList($cps, (int) $selectedKelasId)
                : [];

            $cpsPayload = $cps->map(function ($cp) use ($selectedKelasId, $cpOwnersMap, $idGuru, $user, $cpIdsWithTasks, $allowGlobal, $tpProgressMap) {
                $owner = $cpOwnersMap->get($cp->id_cp);
                $ownerId = $owner ? (int) $owner->id_guru : null;
                $isOwnedByMe = $ownerId !== null && $ownerId === (int) $idGuru;
                $isLockedByOther = $ownerId !== null && $ownerId !== (int) $idGuru;
                $hasTasks = in_array((int) $cp->id_cp, $cpIdsWithTasks, true);
                $creatorName = $cp->creatorUser?->name ?: ($cp->teacher?->nama_guru ?: 'Admin Kurikulum');
                $lastEditorName = $cp->editorUser?->name ?: ($cp->editorTeacher?->nama_guru ?: $creatorName);
                $canModifyCp = $this->canTeacherModifyCp($cp, (int) $idGuru, (int) $user->id);

                return [
                    'id_cp' => $cp->id_cp,
                    'kode_cp' => $cp->kode_cp,
                    'judul_cp' => $cp->judul_cp,
                    'deskripsi_cp' => $cp->deskripsi_cp,
                    'fase' => $cp->fase,
                    'elemen' => $cp->elemen,
                    'is_global' => (bool) ($cp->is_global ?? true),
                    'id_guru' => (int) $cp->id_guru,
                    'creator_name' => $creatorName,
                    'last_editor_name' => $lastEditorName,
                    'last_edited_at' => $cp->updated_at?->format('d M Y H:i'),
                    'can_edit_cp' => $canModifyCp,
                    'can_delete_cp' => $canModifyCp,
                    'sumber_acuan' => $cp->sumber_acuan,
                    'urutan' => $cp->urutan,
                    'status' => $cp->status,
                    'owner_guru_id' => $ownerId,
                    'owner_guru_name' => $owner?->teacher?->nama_guru,
                    'is_owned_by_me' => $isOwnedByMe,
                    'is_locked_by_other' => $isLockedByOther,
                    'can_release' => $isOwnedByMe && !$hasTasks,
                    'materials' => $cp->materials->map(fn ($m) => [
                        'id_cp_material' => $m->id_cp_material,
                        'judul_materi' => $m->judul_materi,
                        'ringkasan' => $m->ringkasan,
                        'tautan_url' => $m->tautan_url,
                        'file_name' => $m->file_name,
                        'file_size' => $m->file_size,
                        'has_file' => !empty($m->file_path),
                        'urutan' => $m->urutan,
                    ])->values(),
                    'tps' => $cp->tps->map(function ($tp) use ($selectedKelasId, $idGuru, $allowGlobal, $tpProgressMap) {
                        $tpIsGlobal = (bool) ($tp->is_global ?? true);
                        return [
                            'id_tp' => $tp->id_tp,
                            'kode_tp' => $tp->kode_tp,
                            'deskripsi_tp' => $tp->deskripsi_tp,
                            'kriteria_ketercapaian' => $tp->kriteria_ketercapaian,
                            'batas_kktp' => $tp->batas_kktp,
                            'target_penilaian_sumatif' => (int) ($tp->target_penilaian_sumatif ?: 1),
                            'urutan' => $tp->urutan,
                            'status_tp' => $tp->status_tp ?? 'AKTIF',
                            'is_global' => $tpIsGlobal,
                            'id_guru' => (int) $tp->id_guru,
                            'can_edit' => $allowGlobal || (!$tpIsGlobal && (int) $tp->id_guru === (int) $idGuru),
                            'material_ids' => $tp->cpMaterials->pluck('id_cp_material')->values(),
                            'teacher_progress' => $tpProgressMap[(int) $tp->id_tp] ?? null,
                            'slots' => $tp->slots->map(function ($slot) use ($selectedKelasId) {
                                $activeClassTask = $selectedKelasId
                                    ? $slot->assignments->firstWhere('id_kelas', $selectedKelasId)
                                    : null;

                                return [
                                    'id_slot' => $slot->id_slot,
                                    'urutan' => $slot->urutan,
                                    'judul' => $slot->judul,
                                    'instruksi' => $slot->instruksi,
                                    'fungsi_asesmen' => $slot->fungsi_asesmen,
                                    'jenis_kegiatan' => $slot->jenis_kegiatan,
                                    'bentuk_bukti' => $slot->bentuk_bukti,
                                    'wajib_urut' => (bool) $slot->wajib_urut,
                                    'max_file_mb' => $slot->max_file_mb,
                                    'allowed_ext' => $slot->allowed_ext ?? CpTpLearningService::DEFAULT_ALLOWED_EXT,
                                    'class_assignments' => $slot->assignments->map(fn ($ca) => [
                                        'id_tugas' => $ca->id_tugas,
                                        'id_kelas' => (int) $ca->id_kelas,
                                        'status' => $ca->status,
                                        'deadline_mode' => $ca->deadline_mode ?? ($ca->has_deadline ? 'TANGGAL' : 'TANPA_BATAS'),
                                        'has_deadline' => (bool) $ca->has_deadline,
                                        'allow_late_submit' => $ca->allow_late_submit !== false,
                                        'deadline' => $ca->deadline?->format('Y-m-d\TH:i'),
                                        'deadline_display' => $ca->deadline?->format('d M Y H:i'),
                                        'submitted_count' => (int) $ca->submitted_count,
                                        'graded_count' => (int) $ca->graded_count,
                                        'revision_count' => (int) $ca->revision_count,
                                    ])->values(),
                                    'active_class_assignment' => $activeClassTask ? [
                                        'id_tugas' => $activeClassTask->id_tugas,
                                        'id_kelas' => (int) $activeClassTask->id_kelas,
                                        'status' => $activeClassTask->status,
                                        'deadline_mode' => $activeClassTask->deadline_mode ?? ($activeClassTask->has_deadline ? 'TANGGAL' : 'TANPA_BATAS'),
                                        'has_deadline' => (bool) $activeClassTask->has_deadline,
                                        'allow_late_submit' => $activeClassTask->allow_late_submit !== false,
                                        'deadline' => $activeClassTask->deadline?->format('Y-m-d\TH:i'),
                                        'deadline_display' => $activeClassTask->deadline?->format('d M Y H:i'),
                                        'submitted_count' => (int) $activeClassTask->submitted_count,
                                        'graded_count' => (int) $activeClassTask->graded_count,
                                        'revision_count' => (int) $activeClassTask->revision_count,
                                    ] : null,
                                ];
                            })->values(),
                        ];
                    })->values(),
                ];
            })->values();

            $questionBanks = QuestionBank::where('id_guru', $idGuru)
                ->where('id_mapel', $selectedMapelId)
                ->get(['id_bank', 'judul']);

            if ($selectedKelasId) {
                $crossTpAssignments = Assignment::with(['mappedTps:id_tp,kode_tp,deskripsi_tp'])
                    ->withCount([
                        'submissions as submitted_count' => fn ($sq) => $sq->whereNotNull('first_submitted_at'),
                        'submissions as graded_count' => fn ($sq) => $sq->where('status', 'DINILAI'),
                    ])
                    ->where('id_mapel', $selectedMapelId)
                    ->where('id_kelas', $selectedKelasId)
                    ->where('is_cross_tp', true)
                    ->orderByDesc('id_tugas')
                    ->get()
                    ->map(fn ($a) => [
                        'id_tugas' => $a->id_tugas,
                        'judul' => $a->judul,
                        'deskripsi' => $a->deskripsi,
                        'jenis_kegiatan' => $a->jenis_kegiatan,
                        'bentuk_bukti' => $a->bentuk_bukti,
                        'fungsi_asesmen' => $a->fungsi_asesmen,
                        'status' => $a->status,
                        'has_deadline' => (bool) $a->has_deadline,
                        'deadline' => $a->deadline?->format('Y-m-d\TH:i'),
                        'submitted_count' => (int) $a->submitted_count,
                        'graded_count' => (int) $a->graded_count,
                        'mapped_tps' => $a->mappedTps->map(fn ($t) => [
                            'id_tp' => $t->id_tp,
                            'kode_tp' => $t->kode_tp,
                            'deskripsi_tp' => $t->deskripsi_tp,
                        ])->values(),
                    ])
                    ->values();

                $matrixRaw = $this->gradingService->calculateClassTpMatrix($selectedKelasId, $selectedMapelId, $academicYear, $semester);
                $tpMatrix = [
                    'kkm' => $matrixRaw['kkm'],
                    'remedial_policy' => $matrixRaw['remedial_policy'],
                    'tps' => $matrixRaw['tps'],
                    'students' => array_values($matrixRaw['students']),
                ];
            }
        }

        $isTeamTeaching = ($selectedKelasId && $selectedMapelId)
            ? $this->cpTpService->isMultiTeacherClassSubject((int) $selectedKelasId, (int) $selectedMapelId)
            : false;

        return Inertia::render('Guru/PerangkatPembelajaran', [
            'subjects' => $subjects,
            'selectedMapelId' => $selectedMapelId,
            'selectedKelasId' => $selectedKelasId,
            'isTeamTeaching' => $isTeamTeaching,
            'academicYear' => $academicYear,
            'semester' => $semester,
            'cps' => $cpsPayload,
            'crossTpAssignments' => $crossTpAssignments,
            'tpMatrix' => $tpMatrix,
            'questionBanks' => $questionBanks,
            'defaultAllowedExt' => CpTpLearningService::DEFAULT_ALLOWED_EXT,
            'allowGlobalCpTpEdit' => $setting->isGlobalCpTpOpen(),
            'canAddCp' => $setting->canTeacherAddCp(),
            'guruCpEditMode' => $setting->resolveGuruCpEditMode(),
            'globalCpTpDeadline' => $setting->global_cp_tp_deadline?->format('Y-m-d'),
        ]);
    }

    public function storeCp(Request $request)
    {
        $this->assertTeacherCanAddCp();

        $user = Auth::user();
        $validated = $request->validate([
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'academic_year' => 'required|string|max:20',
            'semester' => 'required|in:GANJIL,GENAP',
            'fase' => 'nullable|string|max:10',
            'elemen' => 'required_without:judul_cp|nullable|string|max:150',
            'kode_cp' => 'required|string|max:40',
            'judul_cp' => 'nullable|string|max:255',
            'deskripsi_cp' => 'required|string',
            'sumber_acuan' => 'nullable|string|max:255',
            'status' => 'nullable|in:DRAFT,AKTIF',
        ]);

        $this->assertTeachesSubject((int) $user->id_guru, (int) $validated['id_mapel']);

        $elemenName = trim((string) ($validated['elemen'] ?? $validated['judul_cp'] ?? ''));
        $judulCp = trim((string) ($validated['judul_cp'] ?? '')) ?: $elemenName;
        $mode = AppSetting::current()->resolveGuruCpEditMode();
        $isGlobalCp = ($mode === 'COLLABORATIVE');

        $nextOrder = (int) CurriculumCp::where('id_mapel', $validated['id_mapel'])
            ->where('academic_year', $validated['academic_year'])
            ->where('semester', $validated['semester'])
            ->max('urutan') + 1;

        $cp = CurriculumCp::create([
            'id_guru' => $user->id_guru,
            'created_by_user_id' => $user->id,
            'id_mapel' => $validated['id_mapel'],
            'academic_year' => $validated['academic_year'],
            'semester' => $validated['semester'],
            'fase' => $validated['fase'] ?? null,
            'elemen' => $elemenName,
            'kode_cp' => $validated['kode_cp'],
            'judul_cp' => $judulCp,
            'deskripsi_cp' => $validated['deskripsi_cp'],
            'sumber_acuan' => $validated['sumber_acuan'] ?? null,
            'urutan' => $nextOrder,
            'status' => $validated['status'] ?? 'AKTIF',
            'is_global' => $isGlobalCp,
            'updated_by' => $user->id_guru,
            'updated_by_user_id' => $user->id,
        ]);

        CpTpAuditService::record(
            'CP',
            (int) $cp->id_cp,
            (int) $cp->id_mapel,
            $cp->kode_cp,
            'CREATE',
            $user,
            null,
            CpTpAuditService::snapshotCp($cp)
        );

        return back()->with('success', 'Elemen pembelajaran berhasil ditambahkan.');
    }

    public function updateCp(Request $request, $idCp)
    {
        $user = Auth::user();
        $cp = CurriculumCp::findOrFail($idCp);
        $this->assertTeachesSubject((int) $user->id_guru, (int) $cp->id_mapel);

        if (!$this->canTeacherModifyCp($cp, (int) $user->id_guru, (int) $user->id)) {
            abort(403, 'Anda tidak memiliki izin mengubah Elemen CP ini. Pastikan mode penyusunan CP terbuka atau ini adalah Elemen CP buatan Anda sendiri.');
        }

        $validated = $request->validate([
            'fase' => 'nullable|string|max:10',
            'elemen' => 'required_without:judul_cp|nullable|string|max:150',
            'kode_cp' => 'required|string|max:40',
            'judul_cp' => 'nullable|string|max:255',
            'deskripsi_cp' => 'required|string',
            'sumber_acuan' => 'nullable|string|max:255',
            'status' => 'nullable|in:DRAFT,AKTIF',
        ]);

        $elemenName = trim((string) ($validated['elemen'] ?? $validated['judul_cp'] ?? $cp->elemen ?? ''));
        $judulCp = trim((string) ($validated['judul_cp'] ?? '')) ?: $elemenName;
        $before = CpTpAuditService::snapshotCp($cp);

        $cp->update(array_merge($validated, [
            'elemen' => $elemenName,
            'judul_cp' => $judulCp,
            'updated_by' => $user->id_guru,
            'updated_by_user_id' => $user->id,
        ]));

        CpTpAuditService::record(
            'CP',
            (int) $cp->id_cp,
            (int) $cp->id_mapel,
            $cp->kode_cp,
            'UPDATE',
            $user,
            $before,
            CpTpAuditService::snapshotCp($cp->fresh())
        );

        return back()->with('success', 'Elemen pembelajaran berhasil diperbarui.');
    }

    public function destroyCp($idCp)
    {
        $user = Auth::user();
        $cp = CurriculumCp::with('tps')->findOrFail($idCp);
        $this->assertTeachesSubject((int) $user->id_guru, (int) $cp->id_mapel);

        if (!$this->canTeacherModifyCp($cp, (int) $user->id_guru, (int) $user->id)) {
            abort(403, 'Anda tidak memiliki izin menghapus Elemen CP ini.');
        }

        $tpIds = $cp->tps->pluck('id_tp');
        $hasAssignments = Assignment::whereIn('id_tp', $tpIds)->exists();
        $hasKbm = \App\Models\KbmSession::where('id_cp', $cp->id_cp)
            ->when($tpIds->isNotEmpty(), fn ($q) => $q->orWhereIn('id_tp', $tpIds))
            ->exists();
        $hasSubmissions = AssignmentSubmission::whereIn(
            'id_tugas',
            Assignment::whereIn('id_tp', $tpIds)->pluck('id_tugas')
        )->exists();

        if ($hasAssignments || $hasKbm || $hasSubmissions) {
            return back()->with('error', 'Elemen CP tidak dapat dihapus karena sudah digunakan pada sesi KBM, tugas, atau penilaian siswa.');
        }

        $before = CpTpAuditService::snapshotCp($cp);
        $idMapel = (int) $cp->id_mapel;
        $kodeCp = $cp->kode_cp;
        $cpId = (int) $cp->id_cp;

        foreach ($cp->materials as $mat) {
            if ($mat->file_path && Storage::disk('public')->exists($mat->file_path)) {
                Storage::disk('public')->delete($mat->file_path);
            }
        }

        Assignment::whereIn('id_tp', $tpIds)->delete();
        LearningObjective::whereIn('id_tp', $tpIds)->delete();
        $cp->delete();

        CpTpAuditService::record('CP', $cpId, $idMapel, $kodeCp, 'DELETE', $user, $before, null);

        return back()->with('success', 'Capaian Pembelajaran (CP) berhasil dihapus.');
    }

    public function storeCpMaterial(Request $request, $idCp)
    {
        $user = Auth::user();
        $cp = CurriculumCp::findOrFail($idCp);
        $this->assertTeachesSubject((int) $user->id_guru, (int) $cp->id_mapel);

        $validated = $request->validate([
            'id_kelas' => 'nullable|integer|exists:classes,id_kelas',
            'id_tp' => 'nullable|integer|exists:learning_objectives,id_tp',
            'judul_materi' => 'required|string|max:255',
            'ringkasan' => 'nullable|string',
            'tautan_url' => 'nullable|url|max:500',
            'file' => 'nullable|file|max:30720|mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,zip',
        ]);

        $filePath = null;
        $fileName = null;
        $fileSize = null;

        if ($request->hasFile('file')) {
            $f = $request->file('file');
            $filePath = $f->store('cp_materials/' . $cp->id_cp, 'public');
            $fileName = $f->getClientOriginalName();
            $fileSize = $f->getSize();
        }

        $nextOrder = (int) CpMaterial::where('id_cp', $cp->id_cp)->max('urutan') + 1;

        $targetKelasId = $validated['id_kelas'] ?? null;
        $siblingCount = 0;
        if (!empty($targetKelasId)) {
            $siblingIds = $this->cpTpService->getSameGradeSiblingClassIds((int) $user->id_guru, (int) $targetKelasId, (int) $cp->id_mapel);
            if (!empty($siblingIds)) {
                $siblingCount = count($siblingIds);
                // Bagikan ke seluruh kelas se-tingkat pada mapel ini (id_kelas null = lintas kelas pada CP mapel tsb)
                $targetKelasId = null;
            }
        }

        $material = CpMaterial::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $user->id_guru,
            'id_kelas' => $targetKelasId,
            'judul_materi' => $validated['judul_materi'],
            'ringkasan' => $validated['ringkasan'] ?? null,
            'tautan_url' => $validated['tautan_url'] ?? null,
            'file_path' => $filePath,
            'file_name' => $fileName,
            'file_size' => $fileSize,
            'urutan' => $nextOrder,
        ]);

        if (!empty($validated['id_tp'])) {
            $validTp = LearningObjective::where('id_cp', $cp->id_cp)->where('id_tp', (int) $validated['id_tp'])->first();
            if ($validTp) {
                $material->tps()->syncWithoutDetaching([$validTp->id_tp]);
            }
        }

        $msg = $siblingCount > 0
            ? "Materi ajar berhasil ditambahkan dan otomatis tersedia untuk {$siblingCount} kelas sejajar lainnya (grade & mapel sama)."
            : 'Materi ajar berhasil ditambahkan dan langsung dapat dibaca siswa.';

        return back()->with('success', $msg);
    }

    public function destroyCpMaterial($idCpMaterial)
    {
        $user = Auth::user();
        $material = CpMaterial::with('cp')->findOrFail($idCpMaterial);
        $ownerGuruId = $material->id_guru ?? $material->cp?->id_guru;
        if ((int) $ownerGuruId !== (int) $user->id_guru) {
            abort(403, 'Hanya pemilik materi yang dapat menghapus materi ini.');
        }

        if ($material->file_path && Storage::disk('public')->exists($material->file_path)) {
            Storage::disk('public')->delete($material->file_path);
        }

        $material->delete();

        return back()->with('success', 'Materi CP berhasil dihapus.');
    }

    public function downloadCpMaterial($idCpMaterial)
    {
        $user = Auth::user();
        $material = CpMaterial::with('cp')->findOrFail($idCpMaterial);
        $this->assertTeachesSubject((int) $user->id_guru, (int) $material->cp?->id_mapel);
        if (!$material->file_path || !Storage::disk('public')->exists($material->file_path)) {
            abort(404, 'Berkas materi tidak ditemukan.');
        }

        return Storage::disk('public')->download($material->file_path, $material->file_name);
    }

    public function storeTp(Request $request, $idCp)
    {
        $user = Auth::user();
        $cp = CurriculumCp::findOrFail($idCp);
        $this->assertTeachesSubject((int) $user->id_guru, (int) $cp->id_mapel);

        $validated = $request->validate([
            'id_kelas' => 'nullable|integer|exists:classes,id_kelas',
            'kode_tp' => 'nullable|string|max:40',
            'deskripsi_tp' => 'required|string',
            'kriteria_ketercapaian' => 'nullable|string',
            'batas_kktp' => 'nullable|integer|min:0|max:100',
            'target_penilaian_sumatif' => 'nullable|integer|min:1|max:15',
            'material_ids' => 'nullable|array',
            'material_ids.*' => 'integer|exists:cp_materials,id_cp_material',
            'publish_class_ids' => 'nullable|array',
            'publish_class_ids.*' => 'integer|exists:classes,id_kelas',
        ]);

        if (!empty($validated['id_kelas'])) {
            $this->assertTeachesClassSubject((int) $user->id_guru, (int) $validated['id_kelas'], (int) $cp->id_mapel);
            $this->cpTpService->ensureTeacherCanUseCpInClass((int) $cp->id_cp, (int) $validated['id_kelas'], (int) $user->id_guru);
        }

        $isGlobalOpen = (bool) AppSetting::current()->allow_global_cp_tp_edit;
        $targetSumatif = (int) ($validated['target_penilaian_sumatif'] ?? 1);

        DB::transaction(function () use ($cp, $user, $validated, $isGlobalOpen, $targetSumatif) {
            $nextOrder = (int) LearningObjective::where('id_cp', $cp->id_cp)->max('urutan') + 1;
            $kodeTp = trim((string) ($validated['kode_tp'] ?? '')) ?: "TP {$nextOrder}";

            $tp = LearningObjective::create([
                'id_cp' => $cp->id_cp,
                'id_guru' => $user->id_guru,
                'created_by_user_id' => $user->id,
                'id_mapel' => $cp->id_mapel,
                'academic_year' => $cp->academic_year,
                'semester' => $cp->semester,
                'kode_tp' => $kodeTp,
                'deskripsi_tp' => $validated['deskripsi_tp'],
                'kriteria_ketercapaian' => $validated['kriteria_ketercapaian'] ?? null,
                'batas_kktp' => $validated['batas_kktp'] ?? null,
                'target_penilaian_sumatif' => $targetSumatif,
                'urutan' => $nextOrder,
                'status_tp' => 'AKTIF',
                'is_global' => $isGlobalOpen,
                'updated_by' => $user->id_guru,
                'updated_by_user_id' => $user->id,
            ]);

            CpTpAuditService::record('TP', (int) $tp->id_tp, (int) $cp->id_mapel, $tp->kode_tp, 'CREATE', $user, null, CpTpAuditService::snapshotTp($tp));

            if (!empty($validated['material_ids'])) {
                $validMatIds = CpMaterial::where('id_cp', $cp->id_cp)
                    ->whereIn('id_cp_material', $validated['material_ids'])
                    ->pluck('id_cp_material')
                    ->all();
                $tp->cpMaterials()->sync($validMatIds);
            }

            // Buat N slot penilaian berurutan secara otomatis dalam status draft
            $slotsPayload = [];
            for ($i = 1; $i <= $targetSumatif; $i++) {
                $slotsPayload[] = [
                    'judul' => "Tugas {$i}",
                    'instruksi' => null,
                    'fungsi_asesmen' => 'SUMATIF',
                    'jenis_kegiatan' => 'TUGAS',
                    'bentuk_bukti' => 'UPLOAD_FILE',
                    'wajib_urut' => true,
                ];
            }

            $slots = $this->cpTpService->syncSlotsForTp($tp, $targetSumatif, $slotsPayload);

            // Jika kelas sasaran disertakan, siapkan instance DRAFT untuk kelas tersebut
            if (!empty($validated['publish_class_ids'])) {
                foreach ($validated['publish_class_ids'] as $idKelas) {
                    $this->assertTeachesClassSubject((int) $user->id_guru, (int) $idKelas, (int) $cp->id_mapel);
                    $this->cpTpService->ensureTeacherCanUseCpInClass((int) $cp->id_cp, (int) $idKelas, (int) $user->id_guru);
                    foreach ($slots as $slot) {
                        $this->cpTpService->syncSlotAssignmentForClass($slot, (int) $idKelas, (int) $user->id_guru, [
                            'status' => 'DRAFT',
                        ]);
                    }
                }
            }
        });

        return back()->with('success', 'Topik / Tujuan Pembelajaran (TP) berhasil ditambahkan.');
    }

    public function updateTp(Request $request, $idTp)
    {
        $user = Auth::user();
        $tp = LearningObjective::with('cp')->findOrFail($idTp);
        $idMapel = (int) ($tp->id_mapel ?? $tp->cp?->id_mapel);
        $this->assertTeachesSubject((int) $user->id_guru, $idMapel);

        if ($tp->is_global ?? true) {
            $this->assertGlobalCpTpEditable();
        } elseif ((int) $tp->id_guru !== (int) $user->id_guru) {
            abort(403, 'TP tambahan ini hanya dapat diubah oleh guru pembuatnya.');
        }

        $validated = $request->validate([
            'kode_tp' => 'required|string|max:40',
            'deskripsi_tp' => 'required|string',
            'kriteria_ketercapaian' => 'nullable|string',
            'batas_kktp' => 'nullable|integer|min:0|max:100',
            'target_penilaian_sumatif' => 'required|integer|min:1|max:15',
            'material_ids' => 'nullable|array',
            'material_ids.*' => 'integer|exists:cp_materials,id_cp_material',
        ]);

        DB::transaction(function () use ($tp, $user, $validated) {
            $before = CpTpAuditService::snapshotTp($tp);
            $tp->update([
                'kode_tp' => $validated['kode_tp'],
                'deskripsi_tp' => $validated['deskripsi_tp'],
                'kriteria_ketercapaian' => $validated['kriteria_ketercapaian'] ?? null,
                'batas_kktp' => $validated['batas_kktp'] ?? null,
                'updated_by' => $user->id_guru,
                'updated_by_user_id' => $user->id,
            ]);
            CpTpAuditService::record('TP', (int) $tp->id_tp, (int) ($tp->id_mapel ?? $tp->cp?->id_mapel), $tp->kode_tp, 'UPDATE', $user, $before, CpTpAuditService::snapshotTp($tp->fresh()));

            if (array_key_exists('material_ids', $validated) && $tp->id_cp) {
                $validMatIds = CpMaterial::where('id_cp', $tp->id_cp)
                    ->whereIn('id_cp_material', $validated['material_ids'] ?? [])
                    ->pluck('id_cp_material')
                    ->all();
                $tp->cpMaterials()->sync($validMatIds);
            }

            $existingSlots = $tp->slots()->orderBy('urutan')->get();
            $currentCount = $existingSlots->count();
            $desiredCount = (int) $validated['target_penilaian_sumatif'];

            if ($desiredCount !== $currentCount) {
                $payload = [];
                for ($i = 1; $i <= $desiredCount; $i++) {
                    $ex = $existingSlots->firstWhere('urutan', $i);
                    $payload[] = $ex ? [
                        'judul' => $ex->judul,
                        'instruksi' => $ex->instruksi,
                        'fungsi_asesmen' => $ex->fungsi_asesmen,
                        'jenis_kegiatan' => $ex->jenis_kegiatan,
                        'bentuk_bukti' => $ex->bentuk_bukti,
                        'wajib_urut' => $ex->wajib_urut,
                        'max_file_mb' => $ex->max_file_mb,
                        'allowed_ext' => $ex->allowed_ext,
                    ] : [
                        'judul' => "Tugas {$i}",
                        'fungsi_asesmen' => 'SUMATIF',
                        'jenis_kegiatan' => 'TUGAS',
                        'bentuk_bukti' => 'UPLOAD_FILE',
                        'wajib_urut' => true,
                    ];
                }
                $this->cpTpService->syncSlotsForTp($tp, $desiredCount, $payload);
            }
        });

        return back()->with('success', 'Tujuan Pembelajaran (TP) berhasil diperbarui.');
    }

    public function destroyTp($idTp)
    {
        $user = Auth::user();
        $tp = LearningObjective::with('cp')->findOrFail($idTp);
        $idMapel = (int) ($tp->id_mapel ?? $tp->cp?->id_mapel);
        $this->assertTeachesSubject((int) $user->id_guru, $idMapel);

        if ($tp->is_global ?? true) {
            $this->assertGlobalCpTpEditable();
        } elseif ((int) $tp->id_guru !== (int) $user->id_guru) {
            abort(403, 'TP tambahan ini hanya dapat dihapus oleh guru pembuatnya.');
        }

        $taskIds = Assignment::where('id_tp', $tp->id_tp)->pluck('id_tugas');
        $hasKbm = \App\Models\KbmSession::where('id_tp', $tp->id_tp)->exists();
        if ($taskIds->isNotEmpty() || $hasKbm || AssignmentSubmission::whereIn('id_tugas', $taskIds)->exists()) {
            return back()->with('error', 'TP tidak dapat dihapus karena sudah digunakan pada sesi KBM, tugas, atau penilaian siswa.');
        }

        $before = CpTpAuditService::snapshotTp($tp);
        $tpId = (int) $tp->id_tp;
        $kodeTp = $tp->kode_tp;
        Assignment::whereIn('id_tugas', $taskIds)->delete();
        $tp->delete();
        CpTpAuditService::record('TP', $tpId, $idMapel, $kodeTp, 'DELETE', $user, $before, null);

        return back()->with('success', 'Tujuan Pembelajaran (TP) berhasil dihapus.');
    }

    /**
     * Simpan rumusan CP Umum Fase per Mata Pelajaran (saat momen penyusunan global dibuka).
     */
    public function updateCpFase(Request $request)
    {
        $this->assertGlobalCpTpEditable();

        $user = Auth::user();
        $validated = $request->validate([
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'cp_fase_umum' => 'nullable|string',
        ]);

        $this->assertTeachesSubject((int) $user->id_guru, (int) $validated['id_mapel']);

        \App\Models\Subject::where('id_mapel', $validated['id_mapel'])
            ->update(['cp_fase_umum' => $validated['cp_fase_umum'] ?? null]);

        return back()->with('success', 'Rumusan CP Umum Fase berhasil disimpan.');
    }

    /**
     * Impor massal Kerangka CP, Elemen, & TP dari Excel/CSV (saat momen penyusunan global dibuka).
     */
    public function importCpTp(Request $request)
    {
        $this->assertTeacherCanAddCp();

        $user = Auth::user();
        $validated = $request->validate([
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'academic_year' => 'required|string|max:20',
            'semester' => 'required|in:GANJIL,GENAP',
            'rows' => 'required|array|min:1',
            'rows.*.kode_cp' => 'required|string|max:40',
            'rows.*.judul_cp' => 'required|string|max:255',
            'rows.*.deskripsi_cp' => 'nullable|string',
            'rows.*.elemen' => 'nullable|string|max:150',
            'rows.*.fase' => 'nullable|string|max:10',
            'rows.*.kode_tp' => 'nullable|string|max:40',
            'rows.*.deskripsi_tp' => 'nullable|string',
            'rows.*.batas_kktp' => 'nullable|integer|min:0|max:100',
            'rows.*.target_penilaian_sumatif' => 'nullable|integer|min:1|max:15',
        ]);

        $this->assertTeachesSubject((int) $user->id_guru, (int) $validated['id_mapel']);

        $mode = AppSetting::current()->resolveGuruCpEditMode();
        $isCollaborative = ($mode === 'COLLABORATIVE');
        $importedCp = 0;
        $importedTp = 0;

        DB::transaction(function () use ($validated, $user, $isCollaborative, &$importedCp, &$importedTp) {
            foreach ($validated['rows'] as $idx => $row) {
                $kodeCp = trim((string) $row['kode_cp']);
                $cpQuery = CurriculumCp::where('id_mapel', $validated['id_mapel'])
                    ->where('academic_year', $validated['academic_year'])
                    ->where('semester', $validated['semester'])
                    ->where('kode_cp', $kodeCp);

                if (!$isCollaborative) {
                    $cpQuery->where('is_global', false)->where('id_guru', $user->id_guru);
                }

                $cp = $cpQuery->first();

                if (!$cp) {
                    $nextOrder = (int) CurriculumCp::where('id_mapel', $validated['id_mapel'])
                        ->where('academic_year', $validated['academic_year'])
                        ->where('semester', $validated['semester'])
                        ->max('urutan') + 1;

                    $cp = CurriculumCp::create([
                        'id_guru' => $user->id_guru,
                        'created_by_user_id' => $user->id,
                        'id_mapel' => $validated['id_mapel'],
                        'academic_year' => $validated['academic_year'],
                        'semester' => $validated['semester'],
                        'fase' => $row['fase'] ?? null,
                        'elemen' => $row['elemen'] ?? null,
                        'kode_cp' => $kodeCp,
                        'judul_cp' => trim((string) $row['judul_cp']),
                        'deskripsi_cp' => $row['deskripsi_cp'] ?? trim((string) $row['judul_cp']),
                        'urutan' => $nextOrder,
                        'status' => 'AKTIF',
                        'is_global' => $isCollaborative,
                        'updated_by' => $user->id_guru,
                        'updated_by_user_id' => $user->id,
                    ]);
                    CpTpAuditService::record('CP', (int) $cp->id_cp, (int) $cp->id_mapel, $cp->kode_cp, 'IMPORT', $user, null, CpTpAuditService::snapshotCp($cp));
                    $importedCp++;
                } else {
                    $beforeCp = CpTpAuditService::snapshotCp($cp);
                    $cp->update([
                        'elemen' => $row['elemen'] ?? $cp->elemen,
                        'fase' => $row['fase'] ?? $cp->fase,
                        'judul_cp' => trim((string) $row['judul_cp']),
                        'deskripsi_cp' => $row['deskripsi_cp'] ?? $cp->deskripsi_cp,
                        'updated_by' => $user->id_guru,
                        'updated_by_user_id' => $user->id,
                    ]);
                    CpTpAuditService::record('CP', (int) $cp->id_cp, (int) $cp->id_mapel, $cp->kode_cp, 'UPDATE', $user, $beforeCp, CpTpAuditService::snapshotCp($cp->fresh()));
                }

                if (!empty($row['kode_tp']) && !empty($row['deskripsi_tp'])) {
                    $kodeTp = trim((string) $row['kode_tp']);
                    $tp = LearningObjective::where('id_cp', $cp->id_cp)
                        ->where('kode_tp', $kodeTp)
                        ->first();

                    $targetSumatif = (int) ($row['target_penilaian_sumatif'] ?? 1);

                    if (!$tp) {
                        $nextTpOrder = (int) LearningObjective::where('id_cp', $cp->id_cp)->max('urutan') + 1;
                        $tp = LearningObjective::create([
                            'id_cp' => $cp->id_cp,
                            'id_guru' => $user->id_guru,
                            'created_by_user_id' => $user->id,
                            'id_mapel' => $cp->id_mapel,
                            'academic_year' => $cp->academic_year,
                            'semester' => $cp->semester,
                            'kode_tp' => $kodeTp,
                            'deskripsi_tp' => trim((string) $row['deskripsi_tp']),
                            'batas_kktp' => $row['batas_kktp'] ?? null,
                            'target_penilaian_sumatif' => $targetSumatif,
                            'urutan' => $nextTpOrder,
                            'status_tp' => 'AKTIF',
                            'is_global' => $isCollaborative,
                            'updated_by' => $user->id_guru,
                            'updated_by_user_id' => $user->id,
                        ]);

                        $slotsPayload = [];
                        for ($i = 1; $i <= $targetSumatif; $i++) {
                            $slotsPayload[] = [
                                'judul' => "Tugas {$i}",
                                'fungsi_asesmen' => 'SUMATIF',
                                'jenis_kegiatan' => 'TUGAS',
                                'bentuk_bukti' => 'UPLOAD_FILE',
                                'wajib_urut' => true,
                            ];
                        }
                        $this->cpTpService->syncSlotsForTp($tp, $targetSumatif, $slotsPayload);
                        CpTpAuditService::record('TP', (int) $tp->id_tp, (int) $cp->id_mapel, $tp->kode_tp, 'IMPORT', $user, null, CpTpAuditService::snapshotTp($tp));
                        $importedTp++;
                    } else {
                        $beforeTp = CpTpAuditService::snapshotTp($tp);
                        $tp->update([
                            'deskripsi_tp' => trim((string) $row['deskripsi_tp']),
                            'batas_kktp' => $row['batas_kktp'] ?? $tp->batas_kktp,
                            'updated_by' => $user->id_guru,
                            'updated_by_user_id' => $user->id,
                        ]);
                        CpTpAuditService::record('TP', (int) $tp->id_tp, (int) $cp->id_mapel, $tp->kode_tp, 'UPDATE', $user, $beforeTp, CpTpAuditService::snapshotTp($tp->fresh()));
                    }
                }
            }
        });

        return back()->with('success', "Impor selesai: {$importedCp} CP/Elemen baru & {$importedTp} TP baru berhasil ditambahkan.");
    }

    /**
     * Simpan perubahan seluruh slot kegiatan pada 1 TP & opsional publikasikan ke kelas sasaran.
     */
    public function saveTpSlots(Request $request, $idTp)
    {
        $user = Auth::user();
        $tp = LearningObjective::with('cp')->findOrFail($idTp);
        $idMapelTp = (int) ($tp->id_mapel ?? $tp->cp?->id_mapel);
        $this->assertTeachesSubject((int) $user->id_guru, $idMapelTp);

        $validated = $request->validate([
            'slots' => 'required|array|min:1|max:20',
            'slots.*.judul' => 'required|string|max:255',
            'slots.*.instruksi' => 'nullable|string',
            'slots.*.fungsi_asesmen' => 'required|in:SUMATIF,FORMATIF',
            'slots.*.jenis_kegiatan' => 'required|in:TUGAS,PROJECT,ULANGAN_HARIAN,PRAKTIK',
            'slots.*.bentuk_bukti' => 'required|in:UPLOAD_FILE,TEKS_TAUTAN,INPUT_GURU,UJIAN_LIVE',
            'slots.*.wajib_urut' => 'required|boolean',
            'slots.*.max_file_mb' => 'nullable|integer|min:1|max:100',
            'slots.*.allowed_ext' => 'nullable|array',
            'slots.*.allowed_ext.*' => 'string',
            'slots.*.confirm_function_change' => 'nullable|boolean',
            'slots.*.class_status' => 'nullable|in:DRAFT,AKTIF,DITUTUP,SELESAI',
            'slots.*.deadline_mode' => 'nullable|in:HARI_INI,TANGGAL,TANPA_BATAS',
            'slots.*.has_deadline' => 'nullable|boolean',
            'slots.*.allow_late_submit' => 'nullable|boolean',
            'slots.*.deadline' => 'nullable|date',
            'target_class_ids' => 'nullable|array',
            'target_class_ids.*' => 'integer|exists:classes,id_kelas',
        ]);

        $idMapel = (int) ($tp->id_mapel ?? $tp->cp?->id_mapel);
        $hasActivePublication = collect($validated['slots'])
            ->contains(fn ($s) => ($s['class_status'] ?? 'DRAFT') !== 'DRAFT');

        if (!empty($validated['target_class_ids'])) {
            foreach ($validated['target_class_ids'] as $idKelas) {
                $this->assertTeachesClassSubject((int) $user->id_guru, (int) $idKelas, $idMapel);
                if ($hasActivePublication) {
                    $gate = $this->cpTpService->checkTeacherCanAdvanceToTp($tp, (int) $idKelas);
                    if (!$gate['unlocked']) {
                        throw ValidationException::withMessages(['tp_gate' => $gate['reason']]);
                    }
                }
            }
        }

        $sumatifCount = collect($validated['slots'])->where('fungsi_asesmen', 'SUMATIF')->count();

        DB::transaction(function () use ($tp, $sumatifCount, $validated, $user) {
            $syncedSlots = $this->cpTpService->syncSlotsForTp($tp, max(1, $sumatifCount), $validated['slots']);

            if (!empty($validated['target_class_ids'])) {
                foreach ($validated['target_class_ids'] as $idKelas) {
                    foreach ($syncedSlots as $idx => $slot) {
                        $slotInput = $validated['slots'][$idx] ?? [];
                        $this->cpTpService->syncSlotAssignmentForClass(
                            $slot,
                            (int) $idKelas,
                            (int) $user->id_guru,
                            [
                                'status' => $slotInput['class_status'] ?? 'DRAFT',
                                'deadline_mode' => $slotInput['deadline_mode'] ?? null,
                                'has_deadline' => $slotInput['has_deadline'] ?? !empty($slotInput['deadline']),
                                'allow_late_submit' => array_key_exists('allow_late_submit', $slotInput) ? (bool) $slotInput['allow_late_submit'] : true,
                                'deadline' => $slotInput['deadline'] ?? null,
                                'fungsi_asesmen' => $slot->fungsi_asesmen,
                            ]
                        );
                    }
                }
            }
        });

        return back()->with('success', 'Susunan kegiatan & publikasi kelas pada TP berhasil disimpan.');
    }

    /**
     * Buat / perbarui Ulangan Harian Gabungan Beberapa TP (Sumatif Lingkup Materi Lintas TP).
     */
    public function storeCrossTpAssessment(Request $request)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'id_tugas' => 'nullable|integer|exists:assignments,id_tugas',
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
            'target_class_ids' => 'nullable|array',
            'target_class_ids.*' => 'integer|exists:classes,id_kelas',
            'auto_copy_same_grade' => 'nullable|boolean',
            'academic_year' => 'required|string|max:20',
            'semester' => 'required|in:GANJIL,GENAP',
            'judul' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'bentuk_bukti' => 'required|in:INPUT_GURU,UPLOAD_FILE,TEKS_TAUTAN,UJIAN_LIVE',
            'status' => 'required|in:DRAFT,AKTIF,DITUTUP,SELESAI',
            'has_deadline' => 'required|boolean',
            'deadline' => 'nullable|date',
            'tp_ids' => 'required|array|min:2',
            'tp_ids.*' => 'integer|exists:learning_objectives,id_tp',
        ]);

        $existingAssignment = null;
        if (!empty($validated['id_tugas'])) {
            $existingAssignment = Assignment::where('is_cross_tp', true)
                ->findOrFail($validated['id_tugas']);
            $this->assertTeachesClassSubject((int) $user->id_guru, (int) $existingAssignment->id_kelas, (int) $existingAssignment->id_mapel);

            if ($existingAssignment->submissions()->exists()) {
                $scopeErrors = [];
                if ((int) $existingAssignment->id_kelas !== (int) $validated['id_kelas']) {
                    $scopeErrors['id_kelas'] = ['Kelas tidak dapat diubah setelah ada pengumpulan siswa.'];
                }
                if ((int) $existingAssignment->id_mapel !== (int) $validated['id_mapel']) {
                    $scopeErrors['id_mapel'] = ['Mata pelajaran tidak dapat diubah setelah ada pengumpulan siswa.'];
                }
                if ((string) $existingAssignment->academic_year !== (string) $validated['academic_year']) {
                    $scopeErrors['academic_year'] = ['Tahun ajaran tidak dapat diubah setelah ada pengumpulan siswa.'];
                }
                if ((string) $existingAssignment->semester !== (string) $validated['semester']) {
                    $scopeErrors['semester'] = ['Semester tidak dapat diubah setelah ada pengumpulan siswa.'];
                }
                if (!empty($scopeErrors)) {
                    throw ValidationException::withMessages($scopeErrors);
                }
            }
        }

        $this->assertTeachesClassSubject((int) $user->id_guru, (int) $validated['id_kelas'], (int) $validated['id_mapel']);

        // Pastikan seluruh TP yang dipetakan berada dalam scope mapel, tahun ajaran, dan semester yang sama
        $uniqueTpIds = array_values(array_unique(array_map('intval', $validated['tp_ids'])));
        $validTpIds = LearningObjective::whereIn('id_tp', $uniqueTpIds)
            ->where('academic_year', $validated['academic_year'])
            ->where('semester', $validated['semester'])
            ->where(function ($q) use ($validated) {
                $q->where('id_mapel', $validated['id_mapel'])
                    ->orWhereHas('cp', fn ($cq) => $cq->where('id_mapel', $validated['id_mapel']));
            })
            ->pluck('id_tp')
            ->all();

        if (count($validTpIds) !== count($uniqueTpIds) || count($validTpIds) < 2) {
            throw ValidationException::withMessages([
                'tp_ids' => ['Semua TP yang dipilih harus berasal dari mata pelajaran, tahun ajaran, dan semester yang sama (minimal 2 TP).'],
            ]);
        }

        $copiedCrossCount = 0;
        DB::transaction(function () use ($user, $validated, $validTpIds, $existingAssignment, &$copiedCrossCount) {
            $basePayload = [
                'id_mapel' => $validated['id_mapel'],
                'id_guru' => $user->id_guru,
                'id_tp' => null,
                'id_slot' => null,
                'academic_year' => $validated['academic_year'],
                'semester' => $validated['semester'],
                'urutan_tp' => null,
                'judul' => $validated['judul'],
                'deskripsi' => $validated['deskripsi'] ?? null,
                'tipe' => 'HARIAN',
                'fungsi_asesmen' => 'SUMATIF',
                'jenis_kegiatan' => 'ULANGAN_HARIAN',
                'bentuk_bukti' => $validated['bentuk_bukti'],
                'wajib_urut' => false,
                'is_cross_tp' => true,
                'has_deadline' => (bool) $validated['has_deadline'],
                'deadline' => $validated['deadline'] ?? ($validated['has_deadline'] ? now()->addDays(7) : null),
                'max_file_mb' => 20,
                'allowed_ext' => CpTpLearningService::DEFAULT_ALLOWED_EXT,
                'status' => $validated['status'],
            ];

            if ($existingAssignment) {
                $existingAssignment->update(array_merge($basePayload, ['id_kelas' => $validated['id_kelas']]));
                $existingAssignment->mappedTps()->sync($validTpIds);
                return;
            }

            $targetClassIds = !empty($validated['target_class_ids'])
                ? array_values(array_unique(array_map('intval', $validated['target_class_ids'])))
                : [(int) $validated['id_kelas']];

            if (!in_array((int) $validated['id_kelas'], $targetClassIds, true)) {
                array_unshift($targetClassIds, (int) $validated['id_kelas']);
            }

            if (empty($validated['target_class_ids']) && ($validated['auto_copy_same_grade'] ?? true)) {
                $siblings = $this->cpTpService->getSameGradeSiblingClassIds(
                    (int) $user->id_guru,
                    (int) $validated['id_kelas'],
                    (int) $validated['id_mapel']
                );
                $targetClassIds = array_values(array_unique(array_merge($targetClassIds, $siblings)));
            }

            foreach ($targetClassIds as $targetClassId) {
                $this->assertTeachesClassSubject((int) $user->id_guru, (int) $targetClassId, (int) $validated['id_mapel']);
                $assignment = Assignment::create(array_merge($basePayload, ['id_kelas' => $targetClassId]));
                $assignment->mappedTps()->sync($validTpIds);
            }
            $copiedCrossCount = max(0, count($targetClassIds) - 1);
        });

        $msg = $copiedCrossCount > 0
            ? "Ulangan Harian Lintas TP berhasil disimpan & disalin ke {$copiedCrossCount} kelas sejajar."
            : 'Ulangan Harian Lintas TP berhasil disimpan.';

        return back()->with('success', $msg);
    }

    /**
     * Ambil daftar pengumpulan, status buka-kunci, skor per TP, & histori revisi siswa pada 1 tugas/UH (JSON).
     */
    public function assignmentSubmissionsJson($idTugas)
    {
        $user = Auth::user();
        $assignment = Assignment::with([
            'tp',
            'mappedTps:id_tp,kode_tp,deskripsi_tp,batas_kktp',
            'submissions.tpScores',
            'submissions.grader',
            'submissions.histories',
            'dispensations',
        ])->findOrFail($idTugas);

        if ((int) $assignment->id_guru !== (int) $user->id_guru) {
            $this->assertTeachesClassSubject((int) $user->id_guru, (int) $assignment->id_kelas, (int) $assignment->id_mapel);
        }

        $students = Student::where('id_kelas', $assignment->id_kelas)
            ->orderBy('nama_siswa')
            ->get();

        $subsByStudent = $assignment->submissions->keyBy('id_siswa');
        $dispByStudent = $assignment->dispensations->keyBy('id_siswa');

        $rows = $students->map(function ($s) use ($assignment, $subsByStudent, $dispByStudent) {
            $sub = $subsByStudent->get($s->id_siswa);
            $disp = $dispByStudent->get($s->id_siswa);
            $prereq = $this->cpTpService->checkPrerequisite($assignment, (int) $s->id_siswa, (int) $s->id_kelas);

            return [
                'id_siswa' => $s->id_siswa,
                'nis' => $s->nis,
                'nama_siswa' => $s->nama_siswa,
                'unlocked' => $prereq['unlocked'],
                'lock_reason' => $prereq['reason'],
                'via_dispensation' => $prereq['via_dispensation'],
                'dispensation_alasan' => $disp?->alasan,
                'submission' => $sub ? [
                    'id_pengumpulan' => $sub->id_pengumpulan,
                    'file_path' => $sub->file_path ? HybridStorageService::url($sub->file_path) : null,
                    'has_file' => !empty($sub->file_path),
                    'file_name' => $sub->file_name,
                    'jawaban_teks' => $sub->jawaban_teks,
                    'tautan_url' => $sub->tautan_url,
                    'catatan' => $sub->catatan,
                    'submitted_at' => $sub->submitted_at?->format('d M Y H:i'),
                    'first_submitted_at' => $sub->first_submitted_at?->format('d M Y H:i'),
                    'attempt_number' => $sub->attempt_number,
                    'is_late' => (bool) $sub->is_late,
                    'status' => $sub->status,
                    'nilai' => $sub->nilai,
                    'nilai_awal' => $sub->nilai_awal,
                    'is_remedial' => (bool) $sub->is_remedial,
                    'nilai_remedial' => $sub->nilai_remedial,
                    'catatan_remedial' => $sub->catatan_remedial,
                    'feedback' => $sub->feedback,
                    'tp_scores' => $sub->tpScores->map(fn ($ts) => [
                        'id_tp' => $ts->id_tp,
                        'nilai' => $ts->nilai,
                        'catatan' => $ts->catatan,
                    ])->values(),
                    'histories' => $sub->histories->take(8)->map(fn ($h) => [
                        'id' => $h->id,
                        'event_type' => $h->event_type,
                        'nilai_lama' => $h->nilai_lama,
                        'nilai_baru' => $h->nilai_baru,
                        'status_baru' => $h->status_baru,
                        'catatan' => $h->catatan,
                        'waktu' => $h->created_at?->format('d/m/Y H:i'),
                    ])->values(),
                ] : null,
            ];
        })->values();

        return response()->json([
            'assignment' => [
                'id_tugas' => $assignment->id_tugas,
                'judul' => $assignment->judul,
                'deskripsi' => $assignment->deskripsi,
                'urutan_tp' => $assignment->urutan_tp,
                'fungsi_asesmen' => $assignment->fungsi_asesmen,
                'jenis_kegiatan' => $assignment->jenis_kegiatan,
                'bentuk_bukti' => $assignment->bentuk_bukti,
                'is_cross_tp' => (bool) $assignment->is_cross_tp,
                'status' => $assignment->status,
                'mapped_tps' => $assignment->mappedTps,
            ],
            'students' => $rows,
        ]);
    }

    /**
     * Penilaian / Penolakan Perbaikan / Remedial / Input Nilai Langsung Guru (Tes Tulis/Praktik/Lintas TP).
     */
    public function gradeStudent(Request $request, $idTugas)
    {
        $user = Auth::user();
        $assignment = Assignment::with('mappedTps')->findOrFail($idTugas);

        if ((int) $assignment->id_guru !== (int) $user->id_guru) {
            $this->assertTeachesClassSubject((int) $user->id_guru, (int) $assignment->id_kelas, (int) $assignment->id_mapel);
        }

        $validated = $request->validate([
            'id_siswa' => 'required|integer|exists:students,id_siswa',
            'action' => 'required|in:GRADE,REJECT,REMEDIAL',
            'nilai' => 'nullable|integer|min:0|max:100',
            'feedback' => 'nullable|string|max:1000',
            'nilai_remedial' => 'required_if:action,REMEDIAL|nullable|integer|min:0|max:100',
            'catatan_remedial' => 'nullable|string|max:1000',
            'tp_scores' => 'nullable|array',
            'tp_scores.*.id_tp' => 'required_with:tp_scores|integer|exists:learning_objectives,id_tp',
            'tp_scores.*.nilai' => 'nullable|numeric|min:0|max:100',
            'tp_scores.*.catatan' => 'nullable|string|max:255',
        ]);

        $student = Student::where('id_kelas', $assignment->id_kelas)->findOrFail($validated['id_siswa']);

        DB::transaction(function () use ($assignment, $student, $user, $validated) {
            $sub = AssignmentSubmission::where('id_tugas', $assignment->id_tugas)
                ->where('id_siswa', $student->id_siswa)
                ->lockForUpdate()
                ->first();

            // Untuk bentuk bukti INPUT_GURU / UJIAN_LIVE / PRAKTIK (atau penilaian tes tulis UH), guru dapat mengesahkan bukti langsung
            if (!$sub) {
                if ($validated['action'] === 'REJECT') {
                    abort(422, 'Siswa belum mengumpulkan berkas untuk diminta perbaikan.');
                }

                if (in_array($assignment->bentuk_bukti ?? 'UPLOAD_FILE', ['UPLOAD_FILE', 'TEKS_TAUTAN'], true)) {
                    abort(422, 'Siswa belum mengumpulkan tugas ini. Guru tidak dapat membuat pengumpulan siswa.');
                }

                $sub = AssignmentSubmission::create([
                    'id_tugas' => $assignment->id_tugas,
                    'id_siswa' => $student->id_siswa,
                    'file_path' => '',
                    'file_name' => 'Penilaian Langsung Guru',
                    'file_type' => 'text/plain',
                    'file_size' => 0,
                    'catatan' => 'Disahkan langsung oleh guru',
                    'submitted_at' => now(),
                    'first_submitted_at' => now(), // Mengesahkan pembuka kunci urutan berikutnya!
                    'status' => 'TERKIRIM',
                    'attempt_number' => 1,
                ]);
            }

            $oldNilai = $sub->nilai;
            $oldStatus = $sub->status;

            if ($validated['action'] === 'REJECT') {
                // PENTING: first_submitted_at TIDAK dihapus agar tugas berikutnya yang sudah terbuka tidak terkunci ulang!
                $sub->update([
                    'status' => 'DITOLAK',
                    'feedback' => $validated['feedback'] ?? 'Perlu perbaikan sesuai catatan guru.',
                    'graded_at' => now(),
                    'graded_by' => $user->id_guru,
                ]);

                AssignmentSubmissionHistory::create([
                    'id_pengumpulan' => $sub->id_pengumpulan,
                    'id_tugas' => $assignment->id_tugas,
                    'id_siswa' => $student->id_siswa,
                    'event_type' => 'REJECT',
                    'nilai_lama' => $oldNilai,
                    'nilai_baru' => $sub->nilai,
                    'status_lama' => $oldStatus,
                    'status_baru' => 'DITOLAK',
                    'catatan' => $validated['feedback'] ?? 'Perlu perbaikan',
                    'actor_user_id' => $user->id,
                    'actor_role' => $user->role,
                ]);
            } elseif ($validated['action'] === 'REMEDIAL') {
                $nilaiRemedial = (int) ($validated['nilai_remedial'] ?? $validated['nilai'] ?? 0);
                $nilaiAwal = $sub->nilai_awal !== null ? $sub->nilai_awal : $sub->nilai;

                $sub->update([
                    'status' => 'DINILAI',
                    'is_remedial' => true,
                    'nilai_awal' => $nilaiAwal,
                    'nilai_remedial' => $nilaiRemedial,
                    'nilai' => $sub->nilai ?? $nilaiRemedial,
                    'catatan_remedial' => $validated['catatan_remedial'] ?? $validated['feedback'] ?? null,
                    'graded_at' => now(),
                    'graded_by' => $user->id_guru,
                ]);

                AssignmentSubmissionHistory::create([
                    'id_pengumpulan' => $sub->id_pengumpulan,
                    'id_tugas' => $assignment->id_tugas,
                    'id_siswa' => $student->id_siswa,
                    'event_type' => 'REMEDIAL_GRADE',
                    'nilai_lama' => $nilaiAwal,
                    'nilai_baru' => $nilaiRemedial,
                    'status_lama' => $oldStatus,
                    'status_baru' => 'DINILAI',
                    'catatan' => $validated['catatan_remedial'] ?? 'Penilaian hasil remedial',
                    'actor_user_id' => $user->id,
                    'actor_role' => $user->role,
                ]);
            } else {
                // GRADE atau REVISE_GRADE
                $scoreValue = $validated['nilai'] ?? null;
                if ($assignment->is_cross_tp && !empty($validated['tp_scores'])) {
                    $validTpScores = collect($validated['tp_scores'])
                        ->filter(fn ($r) => $r['nilai'] !== null && $r['nilai'] !== '');
                    if ($scoreValue === null && $validTpScores->isNotEmpty()) {
                        $scoreValue = (int) round($validTpScores->avg('nilai'));
                    }
                }

                if ($scoreValue === null) {
                    throw ValidationException::withMessages([
                        'nilai' => ['Nilai wajib diisi (0–100).'],
                    ]);
                }

                $eventType = ($oldStatus === 'DINILAI' && $oldNilai !== null) ? 'REVISE_GRADE' : 'GRADE';

                $sub->update([
                    'nilai' => (int) $scoreValue,
                    'nilai_awal' => $sub->is_remedial ? $sub->nilai_awal : (int) $scoreValue,
                    'feedback' => $validated['feedback'] ?? null,
                    'status' => 'DINILAI',
                    'first_submitted_at' => $sub->first_submitted_at ?? now(),
                    'graded_at' => now(),
                    'graded_by' => $user->id_guru,
                ]);

                if ($assignment->is_cross_tp && !empty($validated['tp_scores'])) {
                    $allowedTpIds = $assignment->mappedTps->pluck('id_tp')->map(fn ($v) => (int) $v)->all();
                    foreach ($validated['tp_scores'] as $tpRow) {
                        if (!in_array((int) $tpRow['id_tp'], $allowedTpIds, true)) {
                            continue;
                        }
                        SubmissionTpScore::updateOrCreate(
                            [
                                'id_pengumpulan' => $sub->id_pengumpulan,
                                'id_tp' => (int) $tpRow['id_tp'],
                            ],
                            [
                                'nilai' => ($tpRow['nilai'] !== null && $tpRow['nilai'] !== '') ? (float) $tpRow['nilai'] : null,
                                'catatan' => $tpRow['catatan'] ?? null,
                            ]
                        );
                    }
                }

                AssignmentSubmissionHistory::create([
                    'id_pengumpulan' => $sub->id_pengumpulan,
                    'id_tugas' => $assignment->id_tugas,
                    'id_siswa' => $student->id_siswa,
                    'event_type' => $eventType,
                    'nilai_lama' => $oldNilai,
                    'nilai_baru' => (int) $scoreValue,
                    'status_lama' => $oldStatus,
                    'status_baru' => 'DINILAI',
                    'catatan' => $validated['feedback'] ?? null,
                    'actor_user_id' => $user->id,
                    'actor_role' => $user->role,
                ]);
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['status' => 'OK', 'message' => 'Penilaian berhasil disimpan.']);
        }

        return back()->with('success', 'Penilaian berhasil disimpan.');
    }

    /**
     * Dispensasi pembukaan kunci urutan tugas oleh guru untuk kondisi khusus (dengan alasan & histori audit).
     */
    public function grantUnlockDispensation(Request $request, $idTugas)
    {
        $user = Auth::user();
        $assignment = Assignment::findOrFail($idTugas);
        if ((int) $assignment->id_guru !== (int) $user->id_guru) {
            $this->assertTeachesClassSubject((int) $user->id_guru, (int) $assignment->id_kelas, (int) $assignment->id_mapel);
        }

        $validated = $request->validate([
            'id_siswa' => 'required|integer|exists:students,id_siswa',
            'alasan' => 'required|string|min:5|max:255',
        ]);

        $student = Student::where('id_kelas', $assignment->id_kelas)->findOrFail($validated['id_siswa']);

        AssignmentUnlockDispensation::updateOrCreate(
            [
                'id_tugas' => $assignment->id_tugas,
                'id_siswa' => $student->id_siswa,
            ],
            [
                'granted_by' => $user->id_guru,
                'alasan' => $validated['alasan'],
            ]
        );

        AssignmentSubmissionHistory::create([
            'id_pengumpulan' => null,
            'id_tugas' => $assignment->id_tugas,
            'id_siswa' => $student->id_siswa,
            'event_type' => 'UNLOCK_DISPENSATION',
            'catatan' => 'Dispensasi buka kunci urutan: ' . $validated['alasan'],
            'actor_user_id' => $user->id,
            'actor_role' => $user->role,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'OK', 'message' => 'Dispensasi pembukaan tugas berhasil diberikan.']);
        }

        return back()->with('success', 'Dispensasi pembukaan tugas berhasil diberikan.');
    }

    /**
     * Sesi KBM Aktif: Tugaskan (Publikasikan AKTIF) slot dari Perangkat Pembelajaran ke kelas sesi ini
     * dengan 3 preset tenggat (HARI_INI / TANGGAL / TANPA_BATAS) tanpa duplikasi.
     */
    public function assignSlotFromKbm(Request $request, $sessionId)
    {
        $user = Auth::user();
        $session = \App\Models\KbmSession::findOrFail($sessionId);

        if ((int) $session->id_guru_aktual !== (int) $user->id_guru && (int) $session->id_guru_terjadwal !== (int) $user->id_guru) {
            $this->assertTeachesClassSubject((int) $user->id_guru, (int) $session->id_kelas, (int) $session->id_mapel);
        }

        $validated = $request->validate([
            'id_slot' => 'required|integer|exists:tp_assessment_slots,id_slot',
            'deadline_mode' => 'required|in:HARI_INI,TANGGAL,TANPA_BATAS',
            'deadline' => 'nullable|date',
            'allow_late_submit' => 'nullable|boolean',
        ]);

        $slot = TpAssessmentSlot::with('tp.cp')->findOrFail($validated['id_slot']);
        if ((int) ($slot->tp?->id_mapel ?? $slot->tp?->cp?->id_mapel) !== (int) $session->id_mapel) {
            abort(422, 'Slot tugas tidak sesuai dengan mata pelajaran sesi KBM ini.');
        }

        if ($slot->tp) {
            $gate = $this->cpTpService->checkTeacherCanAdvanceToTp($slot->tp, (int) $session->id_kelas);
            if (!$gate['unlocked']) {
                throw ValidationException::withMessages(['id_slot' => $gate['reason']]);
            }
        }

        $assignment = $this->cpTpService->syncSlotAssignmentForClass(
            $slot,
            (int) $session->id_kelas,
            (int) $user->id_guru,
            [
                'status' => 'AKTIF',
                'id_kbm_session' => $session->id,
                'deadline_mode' => $validated['deadline_mode'],
                'deadline' => $validated['deadline'] ?? null,
                'allow_late_submit' => array_key_exists('allow_late_submit', $validated) ? (bool) $validated['allow_late_submit'] : true,
            ]
        );

        $session->update([
            'id_cp' => $slot->tp?->id_cp ?? $session->id_cp,
            'id_tp' => $slot->id_tp,
            'id_tugas_fokus' => $assignment->id_tugas,
        ]);

        return back()->with('success', "Tugas '{$assignment->judul}' berhasil ditugaskan ke kelas dan kini tampil di Dashboard Siswa.");
    }

    /**
     * Sesi KBM Aktif (Opsi A): Buat tugas baru langsung dari sesi KBM yang otomatis terhubung ke TP
     * (menambah slot urutan berikutnya pada TP + langsung berstatus AKTIF untuk kelas sesi ini).
     */
    public function createAndAssignTaskFromKbm(Request $request, $sessionId)
    {
        $user = Auth::user();
        $session = \App\Models\KbmSession::findOrFail($sessionId);

        if ((int) $session->id_guru_aktual !== (int) $user->id_guru && (int) $session->id_guru_terjadwal !== (int) $user->id_guru) {
            $this->assertTeachesClassSubject((int) $user->id_guru, (int) $session->id_kelas, (int) $session->id_mapel);
        }

        $validated = $request->validate([
            'id_tp' => 'required|integer|exists:learning_objectives,id_tp',
            'judul' => 'required|string|max:255',
            'instruksi' => 'nullable|string',
            'fungsi_asesmen' => 'required|in:SUMATIF,FORMATIF',
            'jenis_kegiatan' => 'required|in:TUGAS,PROJECT,ULANGAN_HARIAN,PRAKTIK',
            'bentuk_bukti' => 'required|in:UPLOAD_FILE,TEKS_TAUTAN,INPUT_GURU,UJIAN_LIVE',
            'wajib_urut' => 'nullable|boolean',
            'deadline_mode' => 'required|in:HARI_INI,TANGGAL,TANPA_BATAS',
            'deadline' => 'nullable|date',
            'allow_late_submit' => 'nullable|boolean',
            'auto_copy_same_grade' => 'nullable|boolean',
        ]);

        $tp = LearningObjective::with('cp')->findOrFail($validated['id_tp']);
        if ((int) ($tp->id_mapel ?? $tp->cp?->id_mapel) !== (int) $session->id_mapel) {
            abort(422, 'TP yang dipilih bukan milik mata pelajaran sesi KBM ini.');
        }

        if ($tp->id_cp) {
            $this->cpTpService->ensureTeacherCanUseCpInClass((int) $tp->id_cp, (int) $session->id_kelas, (int) $user->id_guru);
        }

        $gate = $this->cpTpService->checkTeacherCanAdvanceToTp($tp, (int) $session->id_kelas);
        if (!$gate['unlocked']) {
            throw ValidationException::withMessages(['id_tp' => $gate['reason']]);
        }

        $setting = AppSetting::current();
        $academicYear = $tp->cp?->academic_year ?? $tp->academic_year ?? $setting->academic_year ?? '2026/2027';
        $semester = $tp->cp?->semester ?? $tp->semester ?? $setting->active_semester ?? 'GANJIL';
        $deadlineResolved = $this->cpTpService->resolveDeadlineFromMode(
            $validated['deadline_mode'],
            $validated['deadline'] ?? null
        );

        $autoCopy = array_key_exists('auto_copy_same_grade', $validated) ? (bool) $validated['auto_copy_same_grade'] : true;
        $copiedCount = 0;

        $assignment = DB::transaction(function () use ($tp, $session, $user, $validated, $academicYear, $semester, $deadlineResolved, $autoCopy, &$copiedCount) {
            $nextSeq = (int) Assignment::where('id_tp', $tp->id_tp)
                ->where('id_kelas', $session->id_kelas)
                ->max('urutan_tp') + 1;

            $baseAttrs = [
                'id_slot' => null,
                'id_tp' => $tp->id_tp,
                'id_mapel' => $session->id_mapel,
                'id_guru' => $user->id_guru,
                'academic_year' => $academicYear,
                'semester' => $semester,
                'judul' => $validated['judul'],
                'deskripsi' => $validated['instruksi'] ?? null,
                'tipe' => $validated['jenis_kegiatan'] === 'PROJECT' ? 'PROJECT' : 'HARIAN',
                'fungsi_asesmen' => $validated['fungsi_asesmen'],
                'jenis_kegiatan' => $validated['jenis_kegiatan'],
                'bentuk_bukti' => $validated['bentuk_bukti'],
                'wajib_urut' => array_key_exists('wajib_urut', $validated) ? (bool) $validated['wajib_urut'] : true,
                'deadline_mode' => $deadlineResolved['deadline_mode'],
                'has_deadline' => $deadlineResolved['has_deadline'],
                'deadline' => $deadlineResolved['deadline'],
                'allow_late_submit' => array_key_exists('allow_late_submit', $validated) ? (bool) $validated['allow_late_submit'] : true,
                'max_file_mb' => 20,
                'allowed_ext' => CpTpLearningService::DEFAULT_ALLOWED_EXT,
                'status' => 'AKTIF',
            ];

            $createdAssignment = Assignment::create(array_merge($baseAttrs, [
                'id_kelas' => $session->id_kelas,
                'id_kbm_session' => $session->id,
                'urutan_tp' => $nextSeq,
            ]));

            $session->update([
                'id_cp' => $tp->id_cp ?? $session->id_cp,
                'id_tp' => $tp->id_tp,
                'id_tugas_fokus' => $createdAssignment->id_tugas,
            ]);

            if ($autoCopy) {
                $siblings = $this->cpTpService->getSameGradeSiblingClassIds(
                    (int) $user->id_guru,
                    (int) $session->id_kelas,
                    (int) $session->id_mapel
                );
                foreach ($siblings as $siblingClassId) {
                    if ($tp->id_cp && !$this->cpTpService->tryClaimCpForClassSilently((int) $tp->id_cp, $siblingClassId, (int) $user->id_guru)) {
                        continue;
                    }
                    $siblingGate = $this->cpTpService->checkTeacherCanAdvanceToTp($tp, $siblingClassId);
                    if (!$siblingGate['unlocked']) {
                        continue;
                    }
                    $siblingSeq = (int) Assignment::where('id_tp', $tp->id_tp)
                        ->where('id_kelas', $siblingClassId)
                        ->max('urutan_tp') + 1;
                    Assignment::create(array_merge($baseAttrs, [
                        'id_kelas' => $siblingClassId,
                        'id_kbm_session' => null,
                        'urutan_tp' => $siblingSeq,
                    ]));
                    $copiedCount++;
                }
            }

            return $createdAssignment;
        });

        $copyNote = $copiedCount > 0 ? " dan otomatis disalin ke {$copiedCount} kelas sejajar (grade & mapel sama)" : '';
        return back()->with('success', "Tugas '{$assignment->judul}' berhasil dibuat pada {$tp->kode_tp}{$copyNote}!");
    }

    /**
     * Guru mengklaim Elemen/CP untuk diajarkan di kelas tertentu (team teaching).
     */
    public function claimCpForClass(Request $request, CurriculumCp $cp)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
        ]);

        $idKelas = (int) $validated['id_kelas'];
        $this->assertTeachesClassSubject((int) $user->id_guru, $idKelas, (int) $cp->id_mapel);

        $this->cpTpService->claimCpForClass((int) $cp->id_cp, $idKelas, (int) $user->id_guru, false);

        return back()->with('success', "Elemen/CP '{$cp->kode_cp}' berhasil Anda ambil untuk kelas ini.");
    }

    /**
     * Guru melepas klaim Elemen/CP di kelas tertentu (bila belum ada tugas/nilai).
     */
    public function releaseCpForClass(Request $request, CurriculumCp $cp)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
        ]);

        $idKelas = (int) $validated['id_kelas'];
        $this->assertTeachesClassSubject((int) $user->id_guru, $idKelas, (int) $cp->id_mapel);

        $this->cpTpService->releaseCpForClass((int) $cp->id_cp, $idKelas, (int) $user->id_guru, false);

        return back()->with('success', "Klaim Elemen/CP '{$cp->kode_cp}' untuk kelas ini telah dilepas.");
    }

    /**
     * Buat tugas cepat langsung pada suatu TP untuk satu/beberapa kelas sasaran.
     */
    public function storeQuickTaskForTp(Request $request, $idTp)
    {
        $user = Auth::user();
        $tp = LearningObjective::with('cp')->findOrFail($idTp);
        $idMapel = (int) ($tp->id_mapel ?? $tp->cp?->id_mapel);
        $this->assertTeachesSubject((int) $user->id_guru, $idMapel);

        $validated = $request->validate([
            'class_ids' => 'required|array|min:1',
            'class_ids.*' => 'integer|exists:classes,id_kelas',
            'judul' => 'required|string|max:255',
            'instruksi' => 'nullable|string',
            'fungsi_asesmen' => 'required|in:SUMATIF,FORMATIF',
            'jenis_kegiatan' => 'required|in:TUGAS,PROJECT,ULANGAN_HARIAN,PRAKTIK',
            'bentuk_bukti' => 'required|in:UPLOAD_FILE,TEKS_TAUTAN,INPUT_GURU,UJIAN_LIVE',
            'status' => 'required|in:AKTIF,DRAFT',
            'deadline_mode' => 'required|in:HARI_INI,TANGGAL,TANPA_BATAS',
            'deadline' => 'nullable|date',
            'allow_late_submit' => 'nullable|boolean',
        ]);

        $setting = AppSetting::current();
        $academicYear = $tp->cp?->academic_year ?? $tp->academic_year ?? $setting->academic_year ?? '2026/2027';
        $semester = $tp->cp?->semester ?? $tp->semester ?? $setting->active_semester ?? 'GANJIL';
        $deadlineResolved = $this->cpTpService->resolveDeadlineFromMode(
            $validated['deadline_mode'],
            $validated['deadline'] ?? null
        );

        DB::transaction(function () use ($tp, $idMapel, $user, $validated, $academicYear, $semester, $deadlineResolved) {
            foreach ($validated['class_ids'] as $rawKelasId) {
                $idKelas = (int) $rawKelasId;
                $this->assertTeachesClassSubject((int) $user->id_guru, $idKelas, $idMapel);
                if ($tp->id_cp) {
                    $this->cpTpService->ensureTeacherCanUseCpInClass((int) $tp->id_cp, $idKelas, (int) $user->id_guru);
                }

                if ($validated['status'] === 'AKTIF') {
                    $gate = $this->cpTpService->checkTeacherCanAdvanceToTp($tp, $idKelas);
                    if (!$gate['unlocked']) {
                        throw ValidationException::withMessages(['status' => $gate['reason']]);
                    }
                }

                $nextSeq = (int) Assignment::where('id_tp', $tp->id_tp)
                    ->where('id_kelas', $idKelas)
                    ->max('urutan_tp') + 1;

                Assignment::create([
                    'id_slot' => null,
                    'id_tp' => $tp->id_tp,
                    'id_mapel' => $idMapel,
                    'id_kelas' => $idKelas,
                    'id_guru' => $user->id_guru,
                    'academic_year' => $academicYear,
                    'semester' => $semester,
                    'urutan_tp' => $nextSeq,
                    'judul' => $validated['judul'],
                    'deskripsi' => $validated['instruksi'] ?? null,
                    'tipe' => $validated['jenis_kegiatan'] === 'PROJECT' ? 'PROJECT' : 'HARIAN',
                    'fungsi_asesmen' => $validated['fungsi_asesmen'],
                    'jenis_kegiatan' => $validated['jenis_kegiatan'],
                    'bentuk_bukti' => $validated['bentuk_bukti'],
                    'wajib_urut' => false,
                    'deadline_mode' => $deadlineResolved['deadline_mode'],
                    'has_deadline' => $deadlineResolved['has_deadline'],
                    'deadline' => $deadlineResolved['deadline'],
                    'allow_late_submit' => array_key_exists('allow_late_submit', $validated) ? (bool) $validated['allow_late_submit'] : true,
                    'max_file_mb' => 20,
                    'allowed_ext' => CpTpLearningService::DEFAULT_ALLOWED_EXT,
                    'status' => $validated['status'],
                ]);
            }
        });

        $count = count($validated['class_ids']);
        $statusLabel = $validated['status'] === 'AKTIF' ? 'langsung aktif di siswa' : 'disimpan sebagai Draft';

        return back()->with('success', "Tugas '{$validated['judul']}' berhasil dibuat untuk {$count} kelas ({$statusLabel}).");
    }
}
