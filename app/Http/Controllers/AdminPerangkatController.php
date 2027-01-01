<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassSubject;
use App\Models\CpTpAuditLog;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\CpTpAuditService;
use App\Services\CpTpLearningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class AdminPerangkatController extends Controller
{
    public function __construct(
        protected CpTpLearningService $cpTpService
    ) {}

    protected function resolveOwnerGuruId(int $idMapel): int
    {
        $user = Auth::user();
        if (!empty($user?->id_guru)) {
            return (int) $user->id_guru;
        }

        $allocatedGuru = ClassSubject::where('id_mapel', $idMapel)
            ->whereNotNull('id_guru_mutlak')
            ->value('id_guru_mutlak');
        if ($allocatedGuru) {
            return (int) $allocatedGuru;
        }

        $anyGuru = Teacher::value('id_guru');
        if (!$anyGuru) {
            abort(422, 'Belum ada data guru di Master Guru untuk menjadi referensi pemilik perangkat.');
        }

        return (int) $anyGuru;
    }

    public function index(Request $request)
    {
        $setting = AppSetting::current();

        $subjects = Subject::where('is_active', true)
            ->orderByRaw("CASE tingkat WHEN 'X' THEN 1 WHEN 'XI' THEN 2 WHEN 'XII' THEN 3 ELSE 4 END")
            ->orderBy('kategori_mapel')
            ->orderBy('nama_mapel')
            ->get(['id_mapel', 'nama_mapel', 'nama_resmi_rapor', 'cp_fase_umum', 'kategori_mapel', 'tingkat', 'jurusan', 'kkm']);

        $selectedMapelId = $request->filled('id_mapel')
            ? (int) $request->input('id_mapel')
            : ($subjects->first()?->id_mapel ? (int) $subjects->first()->id_mapel : null);

        $academicYear = $request->input('academic_year', $setting->academic_year ?? '2026/2027');
        $semester = $request->input('semester', $setting->active_semester ?? 'GANJIL');

        $cpsPayload = [];
        $auditLogs = collect();
        if ($selectedMapelId) {
            $cps = CurriculumCp::with([
                'teacher:id_guru,nama_guru',
                'editorTeacher:id_guru,nama_guru',
                'creatorUser:id,name',
                'editorUser:id,name',
                'tps',
            ])
                ->where('id_mapel', $selectedMapelId)
                ->where('academic_year', $academicYear)
                ->where('semester', $semester)
                ->orderBy('urutan')
                ->orderBy('id_cp')
                ->get();

            $cpsPayload = $cps->map(function ($cp) {
                $creatorName = $cp->creatorUser?->name ?: ($cp->teacher?->nama_guru ?: 'Admin Kurikulum');
                $lastEditorName = $cp->editorUser?->name ?: ($cp->editorTeacher?->nama_guru ?: $creatorName);
                return [
                    'id_cp' => $cp->id_cp,
                    'kode_cp' => $cp->kode_cp,
                    'judul_cp' => $cp->judul_cp,
                    'deskripsi_cp' => $cp->deskripsi_cp,
                    'fase' => $cp->fase,
                    'elemen' => $cp->elemen,
                    'is_global' => (bool) ($cp->is_global ?? true),
                    'creator_name' => $creatorName,
                    'last_editor_name' => $lastEditorName,
                    'last_edited_at' => $cp->updated_at?->format('d M Y H:i'),
                    'sumber_acuan' => $cp->sumber_acuan,
                    'urutan' => $cp->urutan,
                    'status' => $cp->status,
                    'tps' => $cp->tps->map(fn ($tp) => [
                        'id_tp' => $tp->id_tp,
                        'kode_tp' => $tp->kode_tp,
                        'deskripsi_tp' => $tp->deskripsi_tp,
                        'kriteria_ketercapaian' => $tp->kriteria_ketercapaian,
                        'batas_kktp' => $tp->batas_kktp,
                        'target_penilaian_sumatif' => (int) ($tp->target_penilaian_sumatif ?: 1),
                        'urutan' => $tp->urutan,
                        'status_tp' => $tp->status_tp ?? 'AKTIF',
                    ])->values(),
                ];
            })->values();

            $auditLogs = CpTpAuditLog::where('id_mapel', $selectedMapelId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn ($log) => [
                    'id' => $log->id,
                    'entity_type' => $log->entity_type,
                    'entity_id' => $log->entity_id,
                    'kode_item' => $log->kode_item,
                    'action' => $log->action,
                    'actor_name' => $log->actor_name,
                    'actor_role' => $log->actor_role,
                    'before_summary' => $log->before_summary,
                    'after_summary' => $log->after_summary,
                    'created_at' => $log->created_at?->format('d M Y H:i'),
                ])
                ->values();
        }

        $subjectMonitoring = $this->cpTpService->getSubjectCompletionSummary($academicYear, $semester, $subjects);

        return Inertia::render('Admin/PerangkatPembelajaran', [
            'subjects' => $subjects,
            'selectedMapelId' => $selectedMapelId,
            'academicYear' => $academicYear,
            'semester' => $semester,
            'cps' => $cpsPayload,
            'auditLogs' => $auditLogs,
            'allowGlobalCpTpEdit' => (bool) ($setting->allow_global_cp_tp_edit ?? false),
            'subjectMonitoring' => $subjectMonitoring,
        ]);
    }

    public function updateCpFase(Request $request)
    {
        $validated = $request->validate([
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'cp_fase_umum' => 'nullable|string',
        ]);

        Subject::where('id_mapel', $validated['id_mapel'])
            ->update(['cp_fase_umum' => $validated['cp_fase_umum'] ?? null]);

        return back()->with('success', 'Rumusan CP Umum Fase berhasil disimpan.');
    }

    public function storeCp(Request $request)
    {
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

        $elemenName = trim((string) ($validated['elemen'] ?? $validated['judul_cp'] ?? ''));
        $judulCp = trim((string) ($validated['judul_cp'] ?? '')) ?: $elemenName;

        $ownerGuruId = $this->resolveOwnerGuruId((int) $validated['id_mapel']);
        $nextOrder = (int) CurriculumCp::where('id_mapel', $validated['id_mapel'])
            ->where('academic_year', $validated['academic_year'])
            ->where('semester', $validated['semester'])
            ->max('urutan') + 1;

        $cp = CurriculumCp::create([
            'id_guru' => $ownerGuruId,
            'created_by_user_id' => Auth::id(),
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
            'is_global' => true,
            'updated_by' => Auth::user()?->id_guru,
            'updated_by_user_id' => Auth::id(),
        ]);

        CpTpAuditService::record('CP', (int) $cp->id_cp, (int) $cp->id_mapel, $cp->kode_cp, 'CREATE', Auth::user(), null, CpTpAuditService::snapshotCp($cp));

        return back()->with('success', 'Elemen pembelajaran berhasil ditambahkan oleh Admin.');
    }

    public function updateCp(Request $request, $idCp)
    {
        $cp = CurriculumCp::findOrFail($idCp);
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
            'is_global' => true,
            'updated_by' => Auth::user()?->id_guru,
            'updated_by_user_id' => Auth::id(),
        ]));
        CpTpAuditService::record('CP', (int) $cp->id_cp, (int) $cp->id_mapel, $cp->kode_cp, 'UPDATE', Auth::user(), $before, CpTpAuditService::snapshotCp($cp->fresh()));

        return back()->with('success', 'Elemen pembelajaran berhasil diperbarui.');
    }

    public function destroyCp($idCp)
    {
        $cp = CurriculumCp::with(['tps', 'materials'])->findOrFail($idCp);
        $tpIds = $cp->tps->pluck('id_tp');
        $hasSubmissions = AssignmentSubmission::whereIn(
            'id_tugas',
            Assignment::whereIn('id_tp', $tpIds)->pluck('id_tugas')
        )->exists();

        if ($hasSubmissions) {
            return back()->with('error', 'CP tidak dapat dihapus karena sudah terdapat pengumpulan atau nilai siswa pada TP di bawahnya.');
        }

        foreach ($cp->materials as $mat) {
            if ($mat->file_path && Storage::disk('public')->exists($mat->file_path)) {
                Storage::disk('public')->delete($mat->file_path);
            }
        }

        $before = CpTpAuditService::snapshotCp($cp);
        $cpId = (int) $cp->id_cp;
        $idMapel = (int) $cp->id_mapel;
        $kodeCp = $cp->kode_cp;

        Assignment::whereIn('id_tp', $tpIds)->delete();
        LearningObjective::whereIn('id_tp', $tpIds)->delete();
        $cp->delete();

        CpTpAuditService::record('CP', $cpId, $idMapel, $kodeCp, 'DELETE', Auth::user(), $before, null);

        return back()->with('success', 'CP global berhasil dihapus.');
    }

    public function storeTp(Request $request, $idCp)
    {
        $cp = CurriculumCp::findOrFail($idCp);
        $validated = $request->validate([
            'kode_tp' => 'required|string|max:40',
            'deskripsi_tp' => 'required|string',
            'kriteria_ketercapaian' => 'nullable|string',
            'batas_kktp' => 'nullable|integer|min:0|max:100',
            'target_penilaian_sumatif' => 'required|integer|min:1|max:15',
        ]);

        $ownerGuruId = $this->resolveOwnerGuruId((int) $cp->id_mapel);

        DB::transaction(function () use ($cp, $ownerGuruId, $validated) {
            $nextOrder = (int) LearningObjective::where('id_cp', $cp->id_cp)->max('urutan') + 1;

            $tp = LearningObjective::create([
                'id_cp' => $cp->id_cp,
                'id_guru' => $ownerGuruId,
                'id_mapel' => $cp->id_mapel,
                'academic_year' => $cp->academic_year,
                'semester' => $cp->semester,
                'kode_tp' => $validated['kode_tp'],
                'deskripsi_tp' => $validated['deskripsi_tp'],
                'kriteria_ketercapaian' => $validated['kriteria_ketercapaian'] ?? null,
                'batas_kktp' => $validated['batas_kktp'] ?? null,
                'target_penilaian_sumatif' => (int) $validated['target_penilaian_sumatif'],
                'urutan' => $nextOrder,
                'status_tp' => 'AKTIF',
                'is_global' => true,
                'updated_by' => Auth::user()?->id_guru,
            ]);

            $slotsPayload = [];
            for ($i = 1; $i <= (int) $validated['target_penilaian_sumatif']; $i++) {
                $slotsPayload[] = [
                    'judul' => "Tugas {$i}",
                    'instruksi' => null,
                    'fungsi_asesmen' => 'SUMATIF',
                    'jenis_kegiatan' => 'TUGAS',
                    'bentuk_bukti' => 'UPLOAD_FILE',
                    'wajib_urut' => true,
                ];
            }

            $this->cpTpService->syncSlotsForTp($tp, (int) $validated['target_penilaian_sumatif'], $slotsPayload);
        });

        return back()->with('success', 'Tujuan Pembelajaran (TP) global berhasil ditambahkan.');
    }

    public function updateTp(Request $request, $idTp)
    {
        $tp = LearningObjective::findOrFail($idTp);
        $validated = $request->validate([
            'kode_tp' => 'required|string|max:40',
            'deskripsi_tp' => 'required|string',
            'kriteria_ketercapaian' => 'nullable|string',
            'batas_kktp' => 'nullable|integer|min:0|max:100',
            'target_penilaian_sumatif' => 'required|integer|min:1|max:15',
        ]);

        DB::transaction(function () use ($tp, $validated) {
            $tp->update([
                'kode_tp' => $validated['kode_tp'],
                'deskripsi_tp' => $validated['deskripsi_tp'],
                'kriteria_ketercapaian' => $validated['kriteria_ketercapaian'] ?? null,
                'batas_kktp' => $validated['batas_kktp'] ?? null,
                'is_global' => true,
                'updated_by' => Auth::user()?->id_guru,
            ]);

            $existingSlots = $tp->slots()->orderBy('urutan')->get();
            $desiredCount = (int) $validated['target_penilaian_sumatif'];
            if ($desiredCount !== $existingSlots->count()) {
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

        return back()->with('success', 'Tujuan Pembelajaran (TP) global berhasil diperbarui.');
    }

    public function destroyTp($idTp)
    {
        $tp = LearningObjective::findOrFail($idTp);
        $taskIds = Assignment::where('id_tp', $tp->id_tp)->pluck('id_tugas');
        if (AssignmentSubmission::whereIn('id_tugas', $taskIds)->exists()) {
            return back()->with('error', 'TP tidak dapat dihapus karena sudah memiliki pengumpulan atau nilai siswa.');
        }

        Assignment::whereIn('id_tugas', $taskIds)->delete();
        $tp->delete();

        return back()->with('success', 'Tujuan Pembelajaran (TP) global berhasil dihapus.');
    }

    public function importCpTp(Request $request)
    {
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

        $ownerGuruId = $this->resolveOwnerGuruId((int) $validated['id_mapel']);
        $importedCp = 0;
        $importedTp = 0;

        DB::transaction(function () use ($validated, $ownerGuruId, &$importedCp, &$importedTp) {
            foreach ($validated['rows'] as $row) {
                $kodeCp = trim((string) $row['kode_cp']);
                $cp = CurriculumCp::where('id_mapel', $validated['id_mapel'])
                    ->where('academic_year', $validated['academic_year'])
                    ->where('semester', $validated['semester'])
                    ->where('kode_cp', $kodeCp)
                    ->first();

                if (!$cp) {
                    $nextOrder = (int) CurriculumCp::where('id_mapel', $validated['id_mapel'])
                        ->where('academic_year', $validated['academic_year'])
                        ->where('semester', $validated['semester'])
                        ->max('urutan') + 1;

                    $cp = CurriculumCp::create([
                        'id_guru' => $ownerGuruId,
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
                        'is_global' => true,
                        'updated_by' => Auth::user()?->id_guru,
                    ]);
                    $importedCp++;
                } else {
                    $cp->update([
                        'elemen' => $row['elemen'] ?? $cp->elemen,
                        'fase' => $row['fase'] ?? $cp->fase,
                        'judul_cp' => trim((string) $row['judul_cp']),
                        'deskripsi_cp' => $row['deskripsi_cp'] ?? $cp->deskripsi_cp,
                        'is_global' => true,
                        'updated_by' => Auth::user()?->id_guru,
                    ]);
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
                            'id_guru' => $ownerGuruId,
                            'id_mapel' => $cp->id_mapel,
                            'academic_year' => $cp->academic_year,
                            'semester' => $cp->semester,
                            'kode_tp' => $kodeTp,
                            'deskripsi_tp' => trim((string) $row['deskripsi_tp']),
                            'batas_kktp' => $row['batas_kktp'] ?? null,
                            'target_penilaian_sumatif' => $targetSumatif,
                            'urutan' => $nextTpOrder,
                            'status_tp' => 'AKTIF',
                            'is_global' => true,
                            'updated_by' => Auth::user()?->id_guru,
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
                        $importedTp++;
                    } else {
                        $tp->update([
                            'deskripsi_tp' => trim((string) $row['deskripsi_tp']),
                            'batas_kktp' => $row['batas_kktp'] ?? $tp->batas_kktp,
                            'is_global' => true,
                            'updated_by' => Auth::user()?->id_guru,
                        ]);
                    }
                }
            }
        });

        return back()->with('success', "Impor Admin selesai: {$importedCp} CP/Elemen baru & {$importedTp} TP baru.");
    }

    /**
     * Admin Override: Tetapkan atau pindahkan guru pengampu Elemen/CP pada kelas tertentu.
     */
    public function assignCpTeacher(Request $request, $idCp)
    {
        $cp = CurriculumCp::findOrFail($idCp);
        $validated = $request->validate([
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
        ]);

        $idKelas = (int) $validated['id_kelas'];
        if (empty($validated['id_guru'])) {
            $this->cpTpService->releaseCpForClass((int) $cp->id_cp, $idKelas, 0, true);

            return back()->with('success', "Penugasan guru untuk Elemen/CP '{$cp->kode_cp}' pada kelas tersebut dilepas.");
        }

        $this->cpTpService->claimCpForClass((int) $cp->id_cp, $idKelas, (int) $validated['id_guru'], true);

        return back()->with('success', "Guru pengampu Elemen/CP '{$cp->kode_cp}' pada kelas tersebut berhasil ditetapkan.");
    }
}
