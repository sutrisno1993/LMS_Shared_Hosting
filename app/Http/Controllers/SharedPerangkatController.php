<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\CpTpLearningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class SharedPerangkatController extends Controller
{
    public function __construct(
        protected CpTpLearningService $cpTpService
    ) {}

    protected function assertValidToken(string $token, bool $requireOpen = false): AppSetting
    {
        $setting = AppSetting::current();
        $expected = (string) ($setting->shared_cp_tp_token ?? '');

        if ($expected === '' || !hash_equals($expected, $token)) {
            abort(404, 'Link pengisian bersama tidak valid atau sudah kedaluwarsa.');
        }

        if ($requireOpen && ! $setting->isGlobalCpTpOpen()) {
            abort(403, 'Sesi pengisian bersama sedang ditutup atau di luar rentang tanggal yang ditentukan.');
        }

        return $setting;
    }

    protected function resolveOwnerGuruId(int $idMapel, ?int $selectedGuruId = null): int
    {
        if ($selectedGuruId && Teacher::where('id_guru', $selectedGuruId)->exists()) {
            return $selectedGuruId;
        }

        $allocatedGuru = ClassSubject::where('id_mapel', $idMapel)
            ->whereNotNull('id_guru_mutlak')
            ->value('id_guru_mutlak');
        if ($allocatedGuru) {
            return (int) $allocatedGuru;
        }

        $anyGuru = Teacher::value('id_guru');
        if (!$anyGuru) {
            abort(422, 'Belum ada data guru di Master Guru.');
        }

        return (int) $anyGuru;
    }

    public function show(Request $request, string $token)
    {
        $setting = $this->assertValidToken($token, false);
        $academicYear = $request->input('academic_year', $setting->academic_year ?? '2026/2027');
        $semester = $request->input('semester', $setting->active_semester ?? 'GANJIL');
        $isLocked = ! $setting->isGlobalCpTpOpen();

        $rawSubjects = Subject::where('is_active', true)
            ->orderByRaw("CASE tingkat WHEN 'X' THEN 1 WHEN 'XI' THEN 2 WHEN 'XII' THEN 3 ELSE 4 END")
            ->orderBy('kategori_mapel')
            ->orderBy('nama_mapel')
            ->get(['id_mapel', 'nama_mapel', 'nama_resmi_rapor', 'cp_fase_umum', 'kategori_mapel', 'tingkat', 'jurusan', 'kkm']);

        $cpCounts = CurriculumCp::where('academic_year', $academicYear)
            ->select('id_mapel', 'semester', DB::raw('COUNT(*) as cnt'))
            ->groupBy('id_mapel', 'semester')
            ->get()
            ->groupBy('id_mapel');

        $tpCounts = LearningObjective::where(function ($q) use ($academicYear) {
                $q->where('academic_year', $academicYear)->orWhereNull('academic_year');
            })
            ->select('id_mapel', 'semester', DB::raw('COUNT(*) as cnt'))
            ->groupBy('id_mapel', 'semester')
            ->get()
            ->groupBy('id_mapel');

        $completeCount = 0;
        $subjectsPayload = $rawSubjects->map(function ($s) use ($cpCounts, $tpCounts, &$completeCount) {
            $cpsForSub = $cpCounts->get($s->id_mapel, collect());
            $tpsForSub = $tpCounts->get($s->id_mapel, collect());

            $ganjilEl = (int) ($cpsForSub->firstWhere('semester', 'GANJIL')->cnt ?? 0);
            $genapEl = (int) ($cpsForSub->firstWhere('semester', 'GENAP')->cnt ?? 0);
            $ganjilTp = (int) ($tpsForSub->firstWhere('semester', 'GANJIL')->cnt ?? 0);
            $genapTp = (int) ($tpsForSub->firstWhere('semester', 'GENAP')->cnt ?? 0);
            $hasCpFase = !empty(trim((string) $s->cp_fase_umum));
            $isComplete = $hasCpFase && ($ganjilEl + $genapEl) > 0 && ($ganjilTp + $genapTp) > 0;

            if ($isComplete) {
                $completeCount++;
            }

            return [
                'id_mapel' => (int) $s->id_mapel,
                'nama_mapel' => $s->nama_mapel,
                'nama_resmi_rapor' => $s->nama_resmi_rapor,
                'cp_fase_umum' => $s->cp_fase_umum ?? '',
                'kategori_mapel' => $s->kategori_mapel,
                'tingkat' => $s->tingkat,
                'jurusan' => $s->jurusan,
                'kkm' => (int) ($s->kkm ?? 75),
                'has_cp_fase' => $hasCpFase,
                'ganjil_elemen' => $ganjilEl,
                'ganjil_tp' => $ganjilTp,
                'genap_elemen' => $genapEl,
                'genap_tp' => $genapTp,
                'is_complete' => $isComplete,
            ];
        })->values();

        $totalSubjects = $subjectsPayload->count();
        $percent = $totalSubjects > 0 ? (int) round(($completeCount / $totalSubjects) * 100) : 0;

        $selectedMapelId = $request->filled('id_mapel')
            ? (int) $request->input('id_mapel')
            : ($subjectsPayload->first()['id_mapel'] ?? null);

        $cpsPayload = [];
        if ($selectedMapelId && !$isLocked) {
            $cps = CurriculumCp::with(['tps'])
                ->where('id_mapel', $selectedMapelId)
                ->where('academic_year', $academicYear)
                ->where('semester', $semester)
                ->orderBy('urutan')
                ->orderBy('id_cp')
                ->get();

            $cpsPayload = $cps->map(fn ($cp) => [
                'id_cp' => $cp->id_cp,
                'kode_cp' => $cp->kode_cp,
                'judul_cp' => $cp->judul_cp,
                'deskripsi_cp' => $cp->deskripsi_cp,
                'fase' => $cp->fase,
                'elemen' => $cp->elemen,
                'urutan' => $cp->urutan,
                'tps' => $cp->tps->map(fn ($tp) => [
                    'id_tp' => $tp->id_tp,
                    'kode_tp' => $tp->kode_tp,
                    'deskripsi_tp' => $tp->deskripsi_tp,
                    'kriteria_ketercapaian' => $tp->kriteria_ketercapaian,
                    'batas_kktp' => $tp->batas_kktp,
                    'target_penilaian_sumatif' => (int) ($tp->target_penilaian_sumatif ?: 1),
                ])->values(),
            ])->values();
        }

        return Inertia::render('Public/PengisianBersama', [
            'token' => $token,
            'branchName' => $setting->branch_name ?? 'LMS 11 Maret',
            'isLocked' => $isLocked,
            'startDate' => $setting->global_cp_tp_start_date?->format('Y-m-d'),
            'deadline' => $setting->global_cp_tp_deadline?->format('Y-m-d'),
            'academicYear' => $academicYear,
            'semester' => $semester,
            'selectedMapelId' => $selectedMapelId,
            'subjects' => $subjectsPayload,
            'cps' => $cpsPayload,
            'teachers' => Teacher::where('is_active', true)->orderBy('nama_guru')->get(['id_guru', 'nama_guru']),
            'progressSummary' => [
                'total_subjects' => $totalSubjects,
                'complete_subjects' => $completeCount,
                'percent' => $percent,
            ],
        ]);
    }

    public function updateCpFase(Request $request, string $token)
    {
        $this->assertValidToken($token, true);
        $validated = $request->validate([
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'cp_fase_umum' => 'nullable|string',
        ]);

        Subject::where('id_mapel', $validated['id_mapel'])
            ->update(['cp_fase_umum' => $validated['cp_fase_umum'] ?? null]);

        return back()->with('success', 'CP Umum Fase berhasil disimpan.');
    }

    public function storeCp(Request $request, string $token)
    {
        $this->assertValidToken($token, true);
        $validated = $request->validate([
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
            'academic_year' => 'required|string|max:20',
            'semester' => 'required|in:GANJIL,GENAP',
            'fase' => 'nullable|string|max:10',
            'elemen' => 'required_without:judul_cp|nullable|string|max:150',
            'kode_cp' => 'required|string|max:40',
            'judul_cp' => 'nullable|string|max:255',
            'deskripsi_cp' => 'required|string',
        ]);

        $ownerGuruId = $this->resolveOwnerGuruId((int) $validated['id_mapel'], $validated['id_guru'] ?? null);
        $elemenName = trim((string) ($validated['elemen'] ?? $validated['judul_cp'] ?? ''));
        $judulCp = trim((string) ($validated['judul_cp'] ?? '')) ?: $elemenName;

        $nextOrder = (int) CurriculumCp::where('id_mapel', $validated['id_mapel'])
            ->where('academic_year', $validated['academic_year'])
            ->where('semester', $validated['semester'])
            ->max('urutan') + 1;

        CurriculumCp::create([
            'id_guru' => $ownerGuruId,
            'id_mapel' => $validated['id_mapel'],
            'academic_year' => $validated['academic_year'],
            'semester' => $validated['semester'],
            'fase' => $validated['fase'] ?? null,
            'elemen' => $elemenName,
            'kode_cp' => $validated['kode_cp'],
            'judul_cp' => $judulCp,
            'deskripsi_cp' => $validated['deskripsi_cp'],
            'urutan' => $nextOrder,
            'status' => 'AKTIF',
            'is_global' => true,
            'updated_by' => $validated['id_guru'] ?? $ownerGuruId,
        ]);

        return back()->with('success', 'Elemen pembelajaran berhasil ditambahkan.');
    }

    public function updateCp(Request $request, string $token, $idCp)
    {
        $this->assertValidToken($token, true);
        $cp = CurriculumCp::findOrFail($idCp);
        $validated = $request->validate([
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
            'fase' => 'nullable|string|max:10',
            'elemen' => 'required_without:judul_cp|nullable|string|max:150',
            'kode_cp' => 'required|string|max:40',
            'judul_cp' => 'nullable|string|max:255',
            'deskripsi_cp' => 'required|string',
        ]);

        $elemenName = trim((string) ($validated['elemen'] ?? $validated['judul_cp'] ?? $cp->elemen ?? ''));
        $judulCp = trim((string) ($validated['judul_cp'] ?? '')) ?: $elemenName;

        $cp->update([
            'fase' => $validated['fase'] ?? $cp->fase,
            'elemen' => $elemenName,
            'kode_cp' => $validated['kode_cp'],
            'judul_cp' => $judulCp,
            'deskripsi_cp' => $validated['deskripsi_cp'],
            'is_global' => true,
            'updated_by' => $validated['id_guru'] ?? $cp->updated_by,
        ]);

        return back()->with('success', 'Elemen pembelajaran berhasil diperbarui.');
    }

    public function destroyCp(string $token, $idCp)
    {
        $this->assertValidToken($token, true);
        $cp = CurriculumCp::with(['tps', 'materials'])->findOrFail($idCp);
        $tpIds = $cp->tps->pluck('id_tp');
        $hasSubmissions = AssignmentSubmission::whereIn(
            'id_tugas',
            Assignment::whereIn('id_tp', $tpIds)->pluck('id_tugas')
        )->exists();

        if ($hasSubmissions) {
            return back()->with('error', 'Elemen tidak dapat dihapus karena sudah ada pengumpulan/nilai siswa.');
        }

        foreach ($cp->materials as $mat) {
            if ($mat->file_path && Storage::disk('public')->exists($mat->file_path)) {
                Storage::disk('public')->delete($mat->file_path);
            }
        }

        Assignment::whereIn('id_tp', $tpIds)->delete();
        LearningObjective::whereIn('id_tp', $tpIds)->delete();
        $cp->delete();

        return back()->with('success', 'Elemen berhasil dihapus.');
    }

    public function storeTp(Request $request, string $token, $idCp)
    {
        $this->assertValidToken($token, true);
        $cp = CurriculumCp::findOrFail($idCp);
        $validated = $request->validate([
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
            'kode_tp' => 'required|string|max:40',
            'deskripsi_tp' => 'required|string',
            'kriteria_ketercapaian' => 'nullable|string',
            'batas_kktp' => 'nullable|integer|min:0|max:100',
            'target_penilaian_sumatif' => 'required|integer|min:1|max:15',
        ]);

        $ownerGuruId = $this->resolveOwnerGuruId((int) $cp->id_mapel, $validated['id_guru'] ?? null);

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
                'updated_by' => $validated['id_guru'] ?? $ownerGuruId,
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

        return back()->with('success', 'Tujuan Pembelajaran (TP) berhasil ditambahkan.');
    }

    public function updateTp(Request $request, string $token, $idTp)
    {
        $this->assertValidToken($token, true);
        $tp = LearningObjective::findOrFail($idTp);
        $validated = $request->validate([
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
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
                'updated_by' => $validated['id_guru'] ?? $tp->updated_by,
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

        return back()->with('success', 'Tujuan Pembelajaran (TP) berhasil diperbarui.');
    }

    public function destroyTp(string $token, $idTp)
    {
        $this->assertValidToken($token, true);
        $tp = LearningObjective::findOrFail($idTp);
        $taskIds = Assignment::where('id_tp', $tp->id_tp)->pluck('id_tugas');
        if (AssignmentSubmission::whereIn('id_tugas', $taskIds)->exists()) {
            return back()->with('error', 'TP tidak dapat dihapus karena sudah memiliki pengumpulan atau nilai siswa.');
        }

        Assignment::whereIn('id_tugas', $taskIds)->delete();
        $tp->delete();

        return back()->with('success', 'TP berhasil dihapus.');
    }

    public function importCpTp(Request $request, string $token)
    {
        $this->assertValidToken($token, true);
        $validated = $request->validate([
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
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

        $ownerGuruId = $this->resolveOwnerGuruId((int) $validated['id_mapel'], $validated['id_guru'] ?? null);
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
                        'elemen' => $row['elemen'] ?? trim((string) $row['judul_cp']),
                        'kode_cp' => $kodeCp,
                        'judul_cp' => trim((string) $row['judul_cp']),
                        'deskripsi_cp' => $row['deskripsi_cp'] ?? trim((string) $row['judul_cp']),
                        'urutan' => $nextOrder,
                        'status' => 'AKTIF',
                        'is_global' => true,
                        'updated_by' => $validated['id_guru'] ?? $ownerGuruId,
                    ]);
                    $importedCp++;
                } else {
                    $cp->update([
                        'elemen' => $row['elemen'] ?? $cp->elemen,
                        'fase' => $row['fase'] ?? $cp->fase,
                        'judul_cp' => trim((string) $row['judul_cp']),
                        'deskripsi_cp' => $row['deskripsi_cp'] ?? $cp->deskripsi_cp,
                        'is_global' => true,
                        'updated_by' => $validated['id_guru'] ?? $ownerGuruId,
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
                            'updated_by' => $validated['id_guru'] ?? $ownerGuruId,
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
                            'updated_by' => $validated['id_guru'] ?? $ownerGuruId,
                        ]);
                    }
                }
            }
        });

        return back()->with('success', "Impor selesai: {$importedCp} Elemen baru & {$importedTp} TP baru.");
    }
}
