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
use Illuminate\Validation\ValidationException;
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

        $teachers = Teacher::where('is_active', true)->orderBy('nama_guru')->get(['id_guru', 'nama_guru']);
        $teacherNames = Teacher::pluck('nama_guru', 'id_guru');

        $rawSubjects = Subject::where('is_active', true)
            ->orderByRaw("CASE tingkat WHEN 'X' THEN 1 WHEN 'XI' THEN 2 WHEN 'XII' THEN 3 ELSE 4 END")
            ->orderBy('kategori_mapel')
            ->orderBy('nama_mapel')
            ->get(['id_mapel', 'nama_mapel', 'nama_resmi_rapor', 'cp_fase_umum', 'kategori_mapel', 'tingkat', 'jurusan', 'kkm', 'updated_at']);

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
                'cp_fase_updated_at' => $s->updated_at?->toIso8601String(),
                'cp_fase_updated_display' => $s->updated_at?->format('d M H:i'),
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
                'updated_at' => $cp->updated_at?->toIso8601String(),
                'updated_at_display' => $cp->updated_at?->format('d M H:i'),
                'updated_by_name' => $cp->updated_by ? ($teacherNames[$cp->updated_by] ?? null) : null,
                'tps' => $cp->tps->map(fn ($tp) => [
                    'id_tp' => $tp->id_tp,
                    'kode_tp' => $tp->kode_tp,
                    'deskripsi_tp' => $tp->deskripsi_tp,
                    'kriteria_ketercapaian' => $tp->kriteria_ketercapaian,
                    'batas_kktp' => $tp->batas_kktp,
                    'target_penilaian_sumatif' => (int) ($tp->target_penilaian_sumatif ?: 1),
                    'updated_at' => $tp->updated_at?->toIso8601String(),
                    'updated_at_display' => $tp->updated_at?->format('d M H:i'),
                    'updated_by_name' => $tp->updated_by ? ($teacherNames[$tp->updated_by] ?? null) : null,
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
            'teachers' => $teachers,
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
            'expected_updated_at' => 'nullable|string',
        ]);

        DB::transaction(function () use ($validated) {
            $subject = Subject::where('id_mapel', $validated['id_mapel'])
                ->lockForUpdate()
                ->firstOrFail();

            if (!empty($validated['expected_updated_at']) && $subject->updated_at) {
                $currentVer = $subject->updated_at->toIso8601String();
                if ($currentVer !== $validated['expected_updated_at']) {
                    throw ValidationException::withMessages([
                        'conflict' => 'CP Umum Fase baru saja diperbarui oleh guru lain pada '
                            . $subject->updated_at->format('d M H:i:s')
                            . '. Muat ulang data terbaru sebelum menyimpan agar perubahan rekan Anda tidak tertimpa.',
                    ]);
                }
            }

            $subject->update(['cp_fase_umum' => $validated['cp_fase_umum'] ?? null]);
        });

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
        $kodeCp = trim((string) $validated['kode_cp']);

        DB::transaction(function () use ($validated, $ownerGuruId, $elemenName, $judulCp, $kodeCp) {
            $existingInScope = CurriculumCp::where('id_mapel', $validated['id_mapel'])
                ->where('academic_year', $validated['academic_year'])
                ->where('semester', $validated['semester'])
                ->lockForUpdate()
                ->get(['id_cp', 'kode_cp', 'urutan']);

            $duplicate = $existingInScope->first(
                fn ($c) => mb_strtolower(trim((string) $c->kode_cp)) === mb_strtolower($kodeCp)
            );
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'kode_cp' => "Kode Elemen '{$kodeCp}' sudah ada di semester ini (kemungkinan baru ditambahkan guru lain). Gunakan kode lain atau muat ulang data.",
                ]);
            }

            $nextOrder = ((int) $existingInScope->max('urutan')) + 1;

            CurriculumCp::create([
                'id_guru' => $ownerGuruId,
                'id_mapel' => $validated['id_mapel'],
                'academic_year' => $validated['academic_year'],
                'semester' => $validated['semester'],
                'fase' => $validated['fase'] ?? null,
                'elemen' => $elemenName,
                'kode_cp' => $kodeCp,
                'judul_cp' => $judulCp,
                'deskripsi_cp' => $validated['deskripsi_cp'],
                'urutan' => $nextOrder,
                'status' => 'AKTIF',
                'is_global' => true,
                'updated_by' => $validated['id_guru'] ?? $ownerGuruId,
            ]);
        });

        return back()->with('success', 'Elemen pembelajaran berhasil ditambahkan.');
    }

    public function updateCp(Request $request, string $token, $idCp)
    {
        $this->assertValidToken($token, true);
        $validated = $request->validate([
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
            'fase' => 'nullable|string|max:10',
            'elemen' => 'required_without:judul_cp|nullable|string|max:150',
            'kode_cp' => 'required|string|max:40',
            'judul_cp' => 'nullable|string|max:255',
            'deskripsi_cp' => 'required|string',
            'expected_updated_at' => 'nullable|string',
        ]);

        $deletedByOther = false;

        DB::transaction(function () use ($idCp, $validated, &$deletedByOther) {
            $cp = CurriculumCp::lockForUpdate()->find($idCp);
            if (!$cp) {
                $deletedByOther = true;
                return;
            }

            if (!empty($validated['expected_updated_at']) && $cp->updated_at) {
                $currentVer = $cp->updated_at->toIso8601String();
                if ($currentVer !== $validated['expected_updated_at']) {
                    $editorName = $cp->updated_by ? Teacher::where('id_guru', $cp->updated_by)->value('nama_guru') : null;
                    throw ValidationException::withMessages([
                        'conflict' => 'Elemen ini baru saja diperbarui oleh '
                            . ($editorName ?: 'guru lain')
                            . ' pada ' . $cp->updated_at->format('d M H:i:s')
                            . '. Muat ulang halaman sebelum menyimpan agar perubahan tidak tertimpa.',
                    ]);
                }
            }

            $kodeCp = trim((string) $validated['kode_cp']);
            $duplicate = CurriculumCp::where('id_mapel', $cp->id_mapel)
                ->where('academic_year', $cp->academic_year)
                ->where('semester', $cp->semester)
                ->where('id_cp', '!=', $cp->id_cp)
                ->get(['id_cp', 'kode_cp'])
                ->first(fn ($c) => mb_strtolower(trim((string) $c->kode_cp)) === mb_strtolower($kodeCp));

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'kode_cp' => "Kode Elemen '{$kodeCp}' sudah digunakan elemen lain pada semester ini.",
                ]);
            }

            $elemenName = trim((string) ($validated['elemen'] ?? $validated['judul_cp'] ?? $cp->elemen ?? ''));
            $judulCp = trim((string) ($validated['judul_cp'] ?? '')) ?: $elemenName;

            $cp->update([
                'fase' => $validated['fase'] ?? $cp->fase,
                'elemen' => $elemenName,
                'kode_cp' => $kodeCp,
                'judul_cp' => $judulCp,
                'deskripsi_cp' => $validated['deskripsi_cp'],
                'is_global' => true,
                'updated_by' => $validated['id_guru'] ?? $cp->updated_by,
            ]);
        });

        if ($deletedByOther) {
            return back()->with('error', 'Elemen ini sudah dihapus oleh guru lain. Halaman telah diperbarui.');
        }

        return back()->with('success', 'Elemen pembelajaran berhasil diperbarui.');
    }

    public function destroyCp(string $token, $idCp)
    {
        $this->assertValidToken($token, true);

        $status = DB::transaction(function () use ($idCp) {
            $cp = CurriculumCp::with(['tps', 'materials'])->lockForUpdate()->find($idCp);
            if (!$cp) {
                return 'NOT_FOUND';
            }

            $tpIds = $cp->tps->pluck('id_tp');
            $directTaskIds = Assignment::whereIn('id_tp', $tpIds)->pluck('id_tugas');
            $crossTaskIds = $tpIds->isNotEmpty()
                ? DB::table('assignment_tp_mappings')->whereIn('id_tp', $tpIds)->pluck('id_tugas')
                : collect();
            $allTaskIds = $directTaskIds->merge($crossTaskIds)->unique()->values();

            $hasSubmissions = $allTaskIds->isNotEmpty()
                && AssignmentSubmission::whereIn('id_tugas', $allTaskIds)->exists();

            if ($hasSubmissions) {
                return 'HAS_SUBMISSIONS';
            }

            foreach ($cp->materials as $mat) {
                if ($mat->file_path && Storage::disk('public')->exists($mat->file_path)) {
                    Storage::disk('public')->delete($mat->file_path);
                }
            }

            Assignment::whereIn('id_tp', $tpIds)->delete();
            LearningObjective::whereIn('id_tp', $tpIds)->delete();
            $cp->delete();

            return 'DELETED';
        });

        if ($status === 'NOT_FOUND') {
            return back()->with('error', 'Elemen ini sudah dihapus sebelumnya oleh guru lain.');
        }
        if ($status === 'HAS_SUBMISSIONS') {
            return back()->with('error', 'Elemen tidak dapat dihapus karena sudah ada pengumpulan atau nilai siswa.');
        }

        return back()->with('success', 'Elemen berhasil dihapus.');
    }

    public function storeTp(Request $request, string $token, $idCp)
    {
        $this->assertValidToken($token, true);
        $validated = $request->validate([
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
            'kode_tp' => 'required|string|max:40',
            'deskripsi_tp' => 'required|string',
            'kriteria_ketercapaian' => 'nullable|string',
            'batas_kktp' => 'nullable|integer|min:0|max:100',
            'target_penilaian_sumatif' => 'required|integer|min:1|max:15',
        ]);

        $cpMissing = false;

        DB::transaction(function () use ($idCp, $validated, &$cpMissing) {
            $cp = CurriculumCp::lockForUpdate()->find($idCp);
            if (!$cp) {
                $cpMissing = true;
                return;
            }

            $ownerGuruId = $this->resolveOwnerGuruId((int) $cp->id_mapel, $validated['id_guru'] ?? null);
            $kodeTp = trim((string) $validated['kode_tp']);

            $existingTps = LearningObjective::where('id_cp', $cp->id_cp)
                ->lockForUpdate()
                ->get(['id_tp', 'kode_tp', 'urutan']);

            $duplicate = $existingTps->first(
                fn ($t) => mb_strtolower(trim((string) $t->kode_tp)) === mb_strtolower($kodeTp)
            );
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'kode_tp' => "Kode TP '{$kodeTp}' sudah ada di elemen ini (kemungkinan baru ditambahkan guru lain). Gunakan kode lain atau muat ulang data.",
                ]);
            }

            $nextOrder = ((int) $existingTps->max('urutan')) + 1;

            $tp = LearningObjective::create([
                'id_cp' => $cp->id_cp,
                'id_guru' => $ownerGuruId,
                'id_mapel' => $cp->id_mapel,
                'academic_year' => $cp->academic_year,
                'semester' => $cp->semester,
                'kode_tp' => $kodeTp,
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

        if ($cpMissing) {
            return back()->with('error', 'Elemen induk sudah dihapus oleh guru lain. Halaman telah diperbarui.');
        }

        return back()->with('success', 'Tujuan Pembelajaran (TP) berhasil ditambahkan.');
    }

    public function updateTp(Request $request, string $token, $idTp)
    {
        $this->assertValidToken($token, true);
        $validated = $request->validate([
            'id_guru' => 'nullable|integer|exists:teachers,id_guru',
            'kode_tp' => 'required|string|max:40',
            'deskripsi_tp' => 'required|string',
            'kriteria_ketercapaian' => 'nullable|string',
            'batas_kktp' => 'nullable|integer|min:0|max:100',
            'target_penilaian_sumatif' => 'required|integer|min:1|max:15',
            'expected_updated_at' => 'nullable|string',
        ]);

        $deletedByOther = false;

        DB::transaction(function () use ($idTp, $validated, &$deletedByOther) {
            $tp = LearningObjective::lockForUpdate()->find($idTp);
            if (!$tp) {
                $deletedByOther = true;
                return;
            }

            if (!empty($validated['expected_updated_at']) && $tp->updated_at) {
                $currentVer = $tp->updated_at->toIso8601String();
                if ($currentVer !== $validated['expected_updated_at']) {
                    $editorName = $tp->updated_by ? Teacher::where('id_guru', $tp->updated_by)->value('nama_guru') : null;
                    throw ValidationException::withMessages([
                        'conflict' => 'TP ini baru saja diperbarui oleh '
                            . ($editorName ?: 'guru lain')
                            . ' pada ' . $tp->updated_at->format('d M H:i:s')
                            . '. Muat ulang halaman sebelum menyimpan agar perubahan tidak tertimpa.',
                    ]);
                }
            }

            $kodeTp = trim((string) $validated['kode_tp']);
            $duplicate = LearningObjective::where('id_cp', $tp->id_cp)
                ->where('id_tp', '!=', $tp->id_tp)
                ->get(['id_tp', 'kode_tp'])
                ->first(fn ($t) => mb_strtolower(trim((string) $t->kode_tp)) === mb_strtolower($kodeTp));

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'kode_tp' => "Kode TP '{$kodeTp}' sudah digunakan di elemen ini.",
                ]);
            }

            $tp->update([
                'kode_tp' => $kodeTp,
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

        if ($deletedByOther) {
            return back()->with('error', 'TP ini sudah dihapus oleh guru lain. Halaman telah diperbarui.');
        }

        return back()->with('success', 'Tujuan Pembelajaran (TP) berhasil diperbarui.');
    }

    public function destroyTp(string $token, $idTp)
    {
        $this->assertValidToken($token, true);

        $status = DB::transaction(function () use ($idTp) {
            $tp = LearningObjective::lockForUpdate()->find($idTp);
            if (!$tp) {
                return 'NOT_FOUND';
            }

            $directTaskIds = Assignment::where('id_tp', $tp->id_tp)->pluck('id_tugas');
            $crossTaskIds = DB::table('assignment_tp_mappings')->where('id_tp', $tp->id_tp)->pluck('id_tugas');
            $allTaskIds = $directTaskIds->merge($crossTaskIds)->unique()->values();

            if ($allTaskIds->isNotEmpty() && AssignmentSubmission::whereIn('id_tugas', $allTaskIds)->exists()) {
                return 'HAS_SUBMISSIONS';
            }

            Assignment::whereIn('id_tugas', $directTaskIds)->delete();
            $tp->delete();

            return 'DELETED';
        });

        if ($status === 'NOT_FOUND') {
            return back()->with('error', 'TP ini sudah dihapus sebelumnya oleh guru lain.');
        }
        if ($status === 'HAS_SUBMISSIONS') {
            return back()->with('error', 'TP tidak dapat dihapus karena sudah memiliki pengumpulan atau nilai siswa.');
        }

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
                    ->lockForUpdate()
                    ->first();

                if (!$cp) {
                    $nextOrder = (int) CurriculumCp::where('id_mapel', $validated['id_mapel'])
                        ->where('academic_year', $validated['academic_year'])
                        ->where('semester', $validated['semester'])
                        ->lockForUpdate()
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
                        ->lockForUpdate()
                        ->first();

                    $targetSumatif = max(1, min(15, (int) ($row['target_penilaian_sumatif'] ?? 1)));

                    if (!$tp) {
                        $nextTpOrder = (int) LearningObjective::where('id_cp', $cp->id_cp)->lockForUpdate()->max('urutan') + 1;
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
