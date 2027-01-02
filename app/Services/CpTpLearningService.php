<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionHistory;
use App\Models\AssignmentUnlockDispensation;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CpClassTeacher;
use App\Models\CurriculumCp;
use App\Models\KbmSession;
use App\Models\LearningElement;
use App\Models\LearningObjective;
use App\Models\Subject;
use App\Models\SubmissionTpScore;
use App\Models\Teacher;
use App\Models\Timetable;
use App\Models\TpAssessmentSlot;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CpTpLearningService
{
    public const DEFAULT_ALLOWED_EXT = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'xlsx', 'zip'];

    /**
     * Memeriksa apakah sebuah tugas/penilaian terbuka untuk siswa tertentu.
     * Digunakan secara terpusat pada GET daftar, GET detail, dan POST submit (anti-bypass URL/API).
     */
    public function checkPrerequisite(Assignment $assignment, int $idSiswa, ?int $idKelasSiswa = null): array
    {
        if ($idKelasSiswa !== null && (int) $assignment->id_kelas !== (int) $idKelasSiswa) {
            return [
                'unlocked' => false,
                'reason' => 'Tugas ini tidak ditujukan untuk kelas Anda.',
                'blocking_assignment_id' => null,
                'via_dispensation' => false,
            ];
        }

        if ($assignment->status === 'DRAFT') {
            return [
                'unlocked' => false,
                'reason' => 'Kegiatan ini masih berstatus Draft (belum dipublikasikan oleh guru).',
                'blocking_assignment_id' => null,
                'via_dispensation' => false,
            ];
        }

        // Tugas legacy atau tugas urutan ke-1 tidak memiliki prasyarat urutan sebelumnya
        if (!$assignment->id_tp || !$assignment->urutan_tp || (int) $assignment->urutan_tp <= 1) {
            return [
                'unlocked' => true,
                'reason' => null,
                'blocking_assignment_id' => null,
                'via_dispensation' => false,
            ];
        }

        // Cek apakah guru memberikan dispensasi khusus untuk siswa ini pada tugas ini
        $dispensation = AssignmentUnlockDispensation::where('id_tugas', $assignment->id_tugas)
            ->where('id_siswa', $idSiswa)
            ->first();

        if ($dispensation) {
            return [
                'unlocked' => true,
                'reason' => null,
                'blocking_assignment_id' => null,
                'via_dispensation' => true,
            ];
        }

        $currentSeq = (int) $assignment->urutan_tp;

        // 1. Cek seluruh slot template wajib pada TP yang sama dengan urutan < urutan saat ini
        $precedingTemplateSlots = TpAssessmentSlot::where('id_tp', $assignment->id_tp)
            ->where('urutan', '<', $currentSeq)
            ->where('wajib_urut', true)
            ->orderBy('urutan')
            ->get();

        // 2. Ambil seluruh tugas kelas pada (id_kelas, id_tp) dengan urutan < urutan saat ini
        $precedingClassAssignments = Assignment::where('id_kelas', $assignment->id_kelas)
            ->where('id_tp', $assignment->id_tp)
            ->when(
                $assignment->academic_year !== null,
                fn ($q) => $q->where('academic_year', $assignment->academic_year),
                fn ($q) => $q->whereNull('academic_year')
            )
            ->when(
                $assignment->semester !== null,
                fn ($q) => $q->where('semester', $assignment->semester),
                fn ($q) => $q->whereNull('semester')
            )
            ->where('urutan_tp', '<', $currentSeq)
            ->orderBy('urutan_tp')
            ->get();

        $classBySlot = $precedingClassAssignments->whereNotNull('id_slot')->keyBy('id_slot');
        $legacyClassBySeq = $precedingClassAssignments->whereNull('id_slot')->keyBy('urutan_tp');

        // Pastikan tidak ada slot template wajib sebelumnya yang belum dipublikasikan ke kelas ini
        foreach ($precedingTemplateSlots as $tSlot) {
            $classInstance = $classBySlot->get($tSlot->id_slot)
                ?? $legacyClassBySeq->get($tSlot->urutan);
            if (!$classInstance || $classInstance->status === 'DRAFT') {
                return [
                    'unlocked' => false,
                    'reason' => "Terkunci: Prasyarat pengerjaan '{$tSlot->judul}' (Urutan #{$tSlot->urutan}) belum dipublikasikan oleh guru.",
                    'blocking_assignment_id' => $classInstance?->id_tugas,
                    'via_dispensation' => false,
                ];
            }
        }

        // Pastikan setiap tugas kelas wajib sebelumnya memiliki bukti pengumpulan sah pertama (first_submitted_at)
        $precedingSlotIds = $precedingTemplateSlots->pluck('id_slot')->map(fn ($id) => (int) $id)->all();
        foreach ($precedingClassAssignments as $prev) {
            if (!$prev->wajib_urut) {
                continue;
            }

            if ($prev->id_slot && !in_array((int) $prev->id_slot, $precedingSlotIds, true)) {
                continue;
            }

            if ($prev->status === 'DRAFT') {
                return [
                    'unlocked' => false,
                    'reason' => "Terkunci: Prasyarat pengerjaan '{$prev->judul}' belum dipublikasikan oleh guru.",
                    'blocking_assignment_id' => $prev->id_tugas,
                    'via_dispensation' => false,
                ];
            }

            $prevSubmission = AssignmentSubmission::where('id_tugas', $prev->id_tugas)
                ->where('id_siswa', $idSiswa)
                ->whereNotNull('first_submitted_at')
                ->first();

            if (!$prevSubmission) {
                $actionHint = in_array($prev->bentuk_bukti, ['INPUT_GURU', 'UJIAN_LIVE'], true)
                    ? "Menunggu penyelesaian/pengesahan '{$prev->judul}' oleh guru"
                    : "Kumpulkan '{$prev->judul}' terlebih dahulu";

                return [
                    'unlocked' => false,
                    'reason' => "Prasyarat pengerjaan: {$actionHint} untuk membuka kegiatan ke-{$currentSeq} ini.",
                    'blocking_assignment_id' => $prev->id_tugas,
                    'via_dispensation' => false,
                ];
            }

            if ((bool) ($prev->wajib_tuntas_kkm ?? false)) {
                $kkmThreshold = (int) ($assignment->tp?->batas_kktp ?? $assignment->subject?->kkm ?? 75);
                if ($prevSubmission->status !== 'DINILAI' || $prevSubmission->nilai === null || (float) $prevSubmission->nilai < $kkmThreshold) {
                    return [
                        'unlocked' => false,
                        'reason' => "Prasyarat Tuntas KKM: Nilai '{$prev->judul}' harus mencapai minimal {$kkmThreshold} (atau minta dispensasi guru).",
                        'blocking_assignment_id' => $prev->id_tugas,
                        'via_dispensation' => false,
                    ];
                }
            }
        }

        return [
            'unlocked' => true,
            'reason' => null,
            'blocking_assignment_id' => null,
            'via_dispensation' => false,
        ];
    }

    /**
     * Menyesuaikan slot penilaian pada sebuah TP sesuai jumlah target tanpa menghapus pekerjaan siswa.
     */
    public function syncSlotsForTp(LearningObjective $tp, int $targetSumatifCount, array $slotsData = []): Collection
    {
        return DB::transaction(function () use ($tp, $targetSumatifCount, $slotsData) {
            $existingSlots = TpAssessmentSlot::where('id_tp', $tp->id_tp)
                ->orderBy('urutan')
                ->lockForUpdate()
                ->get();

            // Jika slotsData dikirim eksplisit, gunakan panjangnya; jika tidak, minimal sejumlah targetSumatifCount
            $desiredTotalSlots = count($slotsData) > 0
                ? count($slotsData)
                : max($targetSumatifCount, $existingSlots->where('fungsi_asesmen', 'FORMATIF')->count() + $targetSumatifCount);

            // Cegah penghapusan slot yang sudah memiliki penugasan aktif atau pengumpulan siswa
            foreach ($existingSlots as $slot) {
                if ($slot->urutan > $desiredTotalSlots) {
                    $hasSubmissions = AssignmentSubmission::whereIn(
                        'id_tugas',
                        Assignment::where('id_slot', $slot->id_slot)->pluck('id_tugas')
                    )->exists();

                    $hasPublishedClassTask = Assignment::where('id_slot', $slot->id_slot)
                        ->whereIn('status', ['AKTIF', 'SELESAI', 'DITUTUP'])
                        ->exists();

                    if ($hasSubmissions || $hasPublishedClassTask) {
                        throw ValidationException::withMessages([
                            'target_penilaian_sumatif' => "Slot #{$slot->urutan} ('{$slot->judul}') sudah dipublikasikan atau memiliki pengumpulan siswa sehingga jumlah slot tidak dapat dikurangi di bawah {$slot->urutan}.",
                        ]);
                    }

                    // Aman dihapus hanya jika masih murni draft tanpa pengumpulan
                    Assignment::where('id_slot', $slot->id_slot)->where('status', 'DRAFT')->delete();
                    $slot->delete();
                }
            }

            $existingBySeq = TpAssessmentSlot::where('id_tp', $tp->id_tp)->get()->keyBy('urutan');
            $result = collect();

            for ($seq = 1; $seq <= $desiredTotalSlots; $seq++) {
                $payload = $slotsData[$seq - 1] ?? [];
                $existing = $existingBySeq->get($seq);

                $defaultJudul = "Tugas {$seq}";
                $fungsi = $payload['fungsi_asesmen'] ?? ($existing?->fungsi_asesmen ?? 'SUMATIF');
                $jenis = $payload['jenis_kegiatan'] ?? ($existing?->jenis_kegiatan ?? 'TUGAS');
                if ($jenis === 'ULANGAN_HARIAN' && empty($payload['judul']) && !$existing) {
                    $defaultJudul = "Ulangan Harian {$tp->kode_tp}";
                }

                // Kontrol perubahan fungsi_asesmen setelah pengumpulan dimulai
                if ($existing && $existing->fungsi_asesmen !== $fungsi) {
                    $taskIds = Assignment::where('id_slot', $existing->id_slot)->pluck('id_tugas');
                    $anySubmission = AssignmentSubmission::whereIn('id_tugas', $taskIds)->first();
                    if ($anySubmission && empty($payload['confirm_function_change'])) {
                        throw ValidationException::withMessages([
                            'fungsi_asesmen' => "Slot '{$existing->judul}' sudah memiliki pengumpulan siswa. Centang konfirmasi perubahan fungsi asesmen agar nilai tidak berubah tanpa sengaja.",
                        ]);
                    }
                }

                $slotValues = [
                    'judul' => $payload['judul'] ?? ($existing?->judul ?? $defaultJudul),
                    'instruksi' => array_key_exists('instruksi', $payload) ? $payload['instruksi'] : $existing?->instruksi,
                    'fungsi_asesmen' => in_array($fungsi, ['SUMATIF', 'FORMATIF'], true) ? $fungsi : 'SUMATIF',
                    'jenis_kegiatan' => in_array($jenis, ['TUGAS', 'PROJECT', 'ULANGAN_HARIAN', 'PRAKTIK'], true) ? $jenis : 'TUGAS',
                    'bentuk_bukti' => in_array($payload['bentuk_bukti'] ?? ($existing?->bentuk_bukti ?? 'UPLOAD_FILE'), ['UPLOAD_FILE', 'TEKS_TAUTAN', 'INPUT_GURU', 'UJIAN_LIVE'], true)
                        ? ($payload['bentuk_bukti'] ?? ($existing?->bentuk_bukti ?? 'UPLOAD_FILE'))
                        : 'UPLOAD_FILE',
                    'wajib_urut' => array_key_exists('wajib_urut', $payload)
                        ? (bool) $payload['wajib_urut']
                        : ($existing ? (bool) $existing->wajib_urut : true),
                    'max_file_mb' => (int) ($payload['max_file_mb'] ?? ($existing?->max_file_mb ?? 20)),
                    'allowed_ext' => $payload['allowed_ext'] ?? ($existing?->allowed_ext ?? self::DEFAULT_ALLOWED_EXT),
                ];

                $slot = TpAssessmentSlot::updateOrCreate(
                    ['id_tp' => $tp->id_tp, 'urutan' => $seq],
                    $slotValues
                );

                // Sinkronkan metadata non-deadline ke instance kelas yang sudah tertaut ke slot ini
                Assignment::where('id_slot', $slot->id_slot)->update([
                    'judul' => $slot->judul,
                    'deskripsi' => $slot->instruksi,
                    'tipe' => $slot->jenis_kegiatan === 'PROJECT' ? 'PROJECT' : 'HARIAN',
                    'urutan_tp' => $slot->urutan,
                    'fungsi_asesmen' => $slot->fungsi_asesmen,
                    'jenis_kegiatan' => $slot->jenis_kegiatan,
                    'bentuk_bukti' => $slot->bentuk_bukti,
                    'wajib_urut' => $slot->wajib_urut,
                    'max_file_mb' => $slot->max_file_mb,
                    'allowed_ext' => json_encode($slot->allowed_ext ?? self::DEFAULT_ALLOWED_EXT),
                ]);

                $result->push($slot);
            }

            $sumatifCount = $result->where('fungsi_asesmen', 'SUMATIF')->count();
            $tp->update([
                'target_penilaian_sumatif' => max($targetSumatifCount, $sumatifCount, 1),
            ]);

            return $result;
        });
    }

    /**
     * Menghitung kombinasi (deadline_mode, has_deadline, deadline) dari 3 preset cepat guru:
     * - HARI_INI: batas hari ini jam 23:59:59
     * - TANGGAL: tanggal & jam tertentu (misal tugas proyek jangka panjang)
     * - TANPA_BATAS: fleksibel tanpa batas waktu
     */
    public function resolveDeadlineFromMode(?string $mode, ?string $customDeadline = null, ?Assignment $existing = null): array
    {
        $resolvedMode = in_array($mode, ['HARI_INI', 'TANGGAL', 'TANPA_BATAS'], true)
            ? $mode
            : ($existing?->deadline_mode ?: ($customDeadline ? 'TANGGAL' : 'TANPA_BATAS'));

        if ($resolvedMode === 'HARI_INI') {
            return [
                'deadline_mode' => 'HARI_INI',
                'has_deadline' => true,
                'deadline' => now()->endOfDay(),
            ];
        }

        if ($resolvedMode === 'TANGGAL') {
            return [
                'deadline_mode' => 'TANGGAL',
                'has_deadline' => true,
                'deadline' => $customDeadline ?: ($existing?->deadline ?? now()->addDays(7)),
            ];
        }

        return [
            'deadline_mode' => 'TANPA_BATAS',
            'has_deadline' => false,
            'deadline' => $existing?->deadline ?? now()->addMonths(6),
        ];
    }

    /**
     * Mempublikasikan atau menyinkronkan slot TP ke kelas tertentu (dengan deadline & status per kelas).
     */
    public function syncSlotAssignmentForClass(
        TpAssessmentSlot $slot,
        int $idKelas,
        int $idGuru,
        array $classConfig = []
    ): Assignment {
        $tp = $slot->tp()->with('cp')->firstOrFail();
        if ($tp->id_cp) {
            $this->ensureTeacherCanUseCpInClass((int) $tp->id_cp, $idKelas, $idGuru);
        }
        $setting = AppSetting::current();
        $academicYear = $tp->cp?->academic_year ?? $tp->academic_year ?? $setting->academic_year ?? '2026/2027';
        $semester = $tp->cp?->semester ?? $tp->semester ?? $setting->active_semester ?? 'GANJIL';

        $existing = Assignment::where('id_slot', $slot->id_slot)
            ->where('id_kelas', $idKelas)
            ->first();

        $explicitMode = $classConfig['deadline_mode'] ?? null;
        if (!$explicitMode && array_key_exists('has_deadline', $classConfig)) {
            $explicitMode = $classConfig['has_deadline'] ? 'TANGGAL' : 'TANPA_BATAS';
        }
        $deadlineResolved = $this->resolveDeadlineFromMode($explicitMode, $classConfig['deadline'] ?? null, $existing);

        $allowLateSubmit = array_key_exists('allow_late_submit', $classConfig)
            ? (bool) $classConfig['allow_late_submit']
            : ($existing ? (bool) $existing->allow_late_submit : true);

        $status = $classConfig['status'] ?? ($existing?->status ?? 'DRAFT');
        if (!in_array($status, ['DRAFT', 'AKTIF', 'SELESAI', 'DITUTUP'], true)) {
            $status = 'DRAFT';
        }

        // Kontrol perubahan fungsi asesmen bila sudah ada pengumpulan di kelas ini
        if ($existing && isset($classConfig['fungsi_asesmen']) && $existing->fungsi_asesmen !== $classConfig['fungsi_asesmen']) {
            $subs = AssignmentSubmission::where('id_tugas', $existing->id_tugas)->get();
            if ($subs->isNotEmpty()) {
                foreach ($subs as $sub) {
                    AssignmentSubmissionHistory::create([
                        'id_pengumpulan' => $sub->id_pengumpulan,
                        'id_tugas' => $existing->id_tugas,
                        'id_siswa' => $sub->id_siswa,
                        'event_type' => 'CHANGE_FUNCTION',
                        'nilai_lama' => $sub->nilai,
                        'nilai_baru' => $sub->nilai,
                        'status_lama' => $existing->fungsi_asesmen,
                        'status_baru' => $classConfig['fungsi_asesmen'],
                        'catatan' => $classConfig['alasan_perubahan'] ?? 'Perubahan fungsi asesmen oleh guru',
                        'actor_user_id' => auth()->id(),
                        'actor_role' => auth()->user()?->role ?? 'TEACHER',
                    ]);
                }
            }
        }

        return DB::transaction(function () use (
            $slot, $idKelas, $idGuru, $tp, $academicYear, $semester,
            $deadlineResolved, $allowLateSubmit, $status, $classConfig, $existing
        ) {
            return Assignment::updateOrCreate(
                [
                    'id_slot' => $slot->id_slot,
                    'id_kelas' => $idKelas,
                ],
                [
                    'id_tp' => $tp->id_tp,
                    'id_mapel' => $tp->id_mapel ?? $tp->cp?->id_mapel,
                    'id_guru' => $idGuru,
                    'id_kbm_session' => $classConfig['id_kbm_session'] ?? $existing?->id_kbm_session,
                    'academic_year' => $academicYear,
                    'semester' => $semester,
                    'urutan_tp' => $slot->urutan,
                    'judul' => $slot->judul,
                    'deskripsi' => $slot->instruksi,
                    'tipe' => $slot->jenis_kegiatan === 'PROJECT' ? 'PROJECT' : 'HARIAN',
                    'fungsi_asesmen' => $classConfig['fungsi_asesmen'] ?? $slot->fungsi_asesmen,
                    'jenis_kegiatan' => $slot->jenis_kegiatan,
                    'bentuk_bukti' => $slot->bentuk_bukti,
                    'wajib_urut' => $slot->wajib_urut,
                    'deadline_mode' => $deadlineResolved['deadline_mode'],
                    'has_deadline' => $deadlineResolved['has_deadline'],
                    'deadline' => $deadlineResolved['deadline'],
                    'allow_late_submit' => $allowLateSubmit,
                    'max_file_mb' => $slot->max_file_mb,
                    'allowed_ext' => $slot->allowed_ext ?? self::DEFAULT_ALLOWED_EXT,
                    'status' => $status,
                    'id_live_exam' => $classConfig['id_live_exam'] ?? $existing?->id_live_exam,
                ]
            );
        });
    }

    /**
     * Mengecek apakah mapel termasuk kategori produktif/kejuruan.
     */
    public function isProductiveSubject(?Subject $subject): bool
    {
        if (!$subject) {
            return false;
        }
        $kat = strtolower(trim((string) ($subject->kategori_mapel ?? '')));

        return str_contains($kat, 'kejuruan')
            || str_contains($kat, 'produktif')
            || !empty($subject->grup_rapor_produktif);
    }

    /**
     * Mengecek apakah kelas + mapel ini adalah mapel produktif dengan lebih dari 1 guru (team teaching).
     */
    public function isMultiTeacherClassSubject(int $idKelas, int $idMapel): bool
    {
        $subject = Subject::find($idMapel);
        if (!$this->isProductiveSubject($subject)) {
            return false;
        }

        $csIds = ClassSubject::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->pluck('id_class_subject');

        $mutlakIds = ClassSubject::whereIn('id_class_subject', $csIds)
            ->whereNotNull('id_guru_mutlak')
            ->pluck('id_guru_mutlak')
            ->map(fn ($id) => (int) $id)
            ->all();

        $timetableIds = $csIds->isNotEmpty()
            ? Timetable::whereIn('id_class_subject', $csIds)
                ->whereNotNull('id_guru')
                ->pluck('id_guru')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        return count(array_unique(array_merge($mutlakIds, $timetableIds))) > 1;
    }

    /**
     * Peta klaim Elemen/CP pada (kelas, mapel, periode aktif): id_cp => ['id_guru', 'nama_guru'].
     */
    public function getClassMapelCpClaims(int $idKelas, int $idMapel, ?string $academicYear = null, ?string $semester = null): array
    {
        $setting = AppSetting::current();
        $academicYear = $academicYear ?: ($setting->academic_year ?? '2026/2027');
        $semester = $semester ?: ($setting->active_semester ?? 'GANJIL');

        $cpIds = CurriculumCp::where('id_mapel', $idMapel)
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->pluck('id_cp');

        if ($cpIds->isEmpty()) {
            return [];
        }

        return CpClassTeacher::with('teacher:id_guru,nama_guru')
            ->where('id_kelas', $idKelas)
            ->whereIn('id_cp', $cpIds)
            ->get()
            ->mapWithKeys(fn ($row) => [
                (int) $row->id_cp => [
                    'id_guru' => (int) $row->id_guru,
                    'nama_guru' => $row->teacher?->nama_guru ?? 'Guru Pengampu',
                ],
            ])
            ->all();
    }

    /**
     * Deteksi guru yang ditugaskan mengajar mapel produktif di kelas aktif,
     * tetapi belum mengambil/mengklaim satu pun Elemen/CP pada semester aktif.
     */
    public function getMissingProductiveCpClaims(?int $onlyGuruId = null, ?string $academicYear = null, ?string $semester = null): Collection
    {
        $setting = AppSetting::current();
        $academicYear = $academicYear ?: ($setting->academic_year ?? '2026/2027');
        $semester = $semester ?: ($setting->active_semester ?? 'GANJIL');

        $allocations = ClassSubject::with([
            'clas:id_kelas,nama_kelas,is_active',
            'subject:id_mapel,nama_mapel,kategori_mapel,grup_rapor_produktif',
            'guruMutlak:id_guru,nama_guru,no_wa,is_active',
        ])
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->get()
            ->filter(fn ($cs) => $this->isProductiveSubject($cs->subject))
            ->values();

        if ($allocations->isEmpty()) {
            return collect();
        }

        $csIds = $allocations->pluck('id_class_subject')->all();
        $timetableRows = Timetable::with('teacher:id_guru,nama_guru,no_wa,is_active')
            ->whereIn('id_class_subject', $csIds)
            ->whereNotNull('id_guru')
            ->get()
            ->groupBy('id_class_subject');

        $assignments = [];
        foreach ($allocations as $cs) {
            $participants = collect();
            if ($cs->id_guru_mutlak && $cs->guruMutlak && $cs->guruMutlak->is_active !== false) {
                $participants->push($cs->guruMutlak);
            }
            foreach ($timetableRows->get($cs->id_class_subject, collect()) as $tt) {
                if ($tt->teacher && $tt->teacher->is_active !== false) {
                    $participants->push($tt->teacher);
                }
            }

            foreach ($participants->unique('id_guru') as $teacher) {
                if ($onlyGuruId !== null && (int) $teacher->id_guru !== $onlyGuruId) {
                    continue;
                }
                $key = (int) $teacher->id_guru . '-' . (int) $cs->id_kelas . '-' . (int) $cs->id_mapel;
                if (!isset($assignments[$key])) {
                    $assignments[$key] = [
                        'id_guru' => (int) $teacher->id_guru,
                        'nama_guru' => $teacher->nama_guru,
                        'no_wa' => $teacher->no_wa,
                        'id_kelas' => (int) $cs->id_kelas,
                        'nama_kelas' => $cs->clas?->nama_kelas ?? '-',
                        'id_mapel' => (int) $cs->id_mapel,
                        'nama_mapel' => $cs->subject?->nama_mapel ?? '-',
                    ];
                }
            }
        }

        if (empty($assignments)) {
            return collect();
        }

        $mapelIds = collect($assignments)->pluck('id_mapel')->unique()->values()->all();
        $cpsByMapel = CurriculumCp::whereIn('id_mapel', $mapelIds)
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->get(['id_cp', 'id_mapel', 'id_guru', 'is_global'])
            ->groupBy('id_mapel');

        $allCpIds = $cpsByMapel->flatten(1)->pluck('id_cp')->unique()->values()->all();
        $claimsByKelasMap = [];
        $claimedCpSetByKelas = [];

        if (!empty($allCpIds)) {
            $claimRows = CpClassTeacher::whereIn('id_cp', $allCpIds)->get(['id_cp', 'id_kelas', 'id_guru']);
            foreach ($claimRows as $cr) {
                $gkKey = (int) $cr->id_guru . '-' . (int) $cr->id_kelas;
                $claimsByKelasMap[$gkKey][(int) $cr->id_cp] = true;
                $claimedCpSetByKelas[(int) $cr->id_kelas][(int) $cr->id_cp] = (int) $cr->id_guru;
            }
        }

        $missing = collect();
        foreach ($assignments as $a) {
            $idGuru = $a['id_guru'];
            $idKelas = $a['id_kelas'];
            $idMapel = $a['id_mapel'];

            $visibleCps = $cpsByMapel->get($idMapel, collect())->filter(function ($cp) use ($idGuru) {
                return ($cp->is_global === true || $cp->is_global === null) || (int) $cp->id_guru === $idGuru;
            })->values();

            $gkKey = $idGuru . '-' . $idKelas;
            $guruClaims = $claimsByKelasMap[$gkKey] ?? [];
            $hasClaimedInMapel = $visibleCps->contains(fn ($cp) => isset($guruClaims[(int) $cp->id_cp]));

            if ($hasClaimedInMapel) {
                continue;
            }

            $totalCps = $visibleCps->count();
            $unclaimedCps = $visibleCps->filter(fn ($cp) => !isset($claimedCpSetByKelas[$idKelas][(int) $cp->id_cp]))->count();

            $statusReason = $totalCps === 0
                ? 'BELUM_ADA_CP_MASTER'
                : ($unclaimedCps === 0 ? 'SEMUA_CP_SUDAH_DIKLAIM_TIM' : 'BELUM_AMBIL_CP');

            $missing->push([
                ...$a,
                'total_cp_count' => $totalCps,
                'unclaimed_cp_count' => $unclaimedCps,
                'status_reason' => $statusReason,
                'href' => "/guru/perangkat-pembelajaran?id_mapel={$idMapel}&id_kelas={$idKelas}",
            ]);
        }

        return $missing
            ->sortBy([
                ['nama_kelas', 'asc'],
                ['nama_mapel', 'asc'],
                ['nama_guru', 'asc'],
            ])
            ->values();
    }

    /**
     * Klaim / tetapkan kepemilikan Elemen/CP untuk 1 guru di 1 kelas tertentu.
     * Menjamin secara atomik tidak ada 2 guru mengampu CP yang sama pada kelas yang sama.
     */
    public function claimCpForClass(int $idCp, int $idKelas, int $idGuru, bool $byAdmin = false): CpClassTeacher
    {
        try {
            return DB::transaction(function () use ($idCp, $idKelas, $idGuru, $byAdmin) {
                $existing = CpClassTeacher::with('teacher')
                    ->where('id_cp', $idCp)
                    ->where('id_kelas', $idKelas)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if ($byAdmin) {
                        $existing->update([
                            'id_guru' => $idGuru,
                            'assigned_by_admin' => true,
                        ]);

                        return $existing->fresh('teacher');
                    }

                    if ((int) $existing->id_guru === $idGuru) {
                        return $existing;
                    }

                    $ownerName = $existing->teacher?->nama_guru ?? 'guru lain';
                    throw ValidationException::withMessages([
                        'cp_claim' => "Elemen/CP ini sudah diampu oleh {$ownerName} di kelas ini.",
                    ]);
                }

                return CpClassTeacher::create([
                    'id_cp' => $idCp,
                    'id_kelas' => $idKelas,
                    'id_guru' => $idGuru,
                    'assigned_by_admin' => $byAdmin,
                ]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062 || $e->getCode() === '23000') {
                $existing = CpClassTeacher::with('teacher')
                    ->where('id_cp', $idCp)
                    ->where('id_kelas', $idKelas)
                    ->first();
                if ($existing && (int) $existing->id_guru === $idGuru) {
                    return $existing;
                }
                $ownerName = $existing?->teacher?->nama_guru ?? 'guru lain';
                throw ValidationException::withMessages([
                    'cp_claim' => "Elemen/CP ini baru saja diambil oleh {$ownerName} di kelas ini.",
                ]);
            }

            throw $e;
        }
    }

    /**
     * Memastikan guru berhak mengajar/memberi tugas pada Elemen/CP di kelas ini.
     * Jika masih kosong di kelas tersebut, otomatis diklaim untuk guru ini secara atomik.
     */
    public function ensureTeacherCanUseCpInClass(int $idCp, int $idKelas, int $idGuru): CpClassTeacher
    {
        return $this->claimCpForClass($idCp, $idKelas, $idGuru, false);
    }

    /**
     * Melepas klaim Elemen/CP di kelas tertentu (guru hanya boleh melepas jika belum ada tugas aktif).
     */
    public function releaseCpForClass(int $idCp, int $idKelas, int $idGuru, bool $byAdmin = false): void
    {
        DB::transaction(function () use ($idCp, $idKelas, $idGuru, $byAdmin) {
            $existing = CpClassTeacher::where('id_cp', $idCp)
                ->where('id_kelas', $idKelas)
                ->lockForUpdate()
                ->first();

            if (!$existing) {
                return;
            }

            if (!$byAdmin && (int) $existing->id_guru !== $idGuru) {
                throw ValidationException::withMessages([
                    'cp_claim' => 'Anda tidak berhak melepas Elemen/CP yang diampu guru lain.',
                ]);
            }

            if (!$byAdmin) {
                $tpIds = LearningObjective::where('id_cp', $idCp)->pluck('id_tp');
                $hasTasks = $tpIds->isNotEmpty() && Assignment::where('id_kelas', $idKelas)
                    ->where('id_guru', $existing->id_guru)
                    ->whereIn('id_tp', $tpIds)
                    ->exists();

                if ($hasTasks) {
                    throw ValidationException::withMessages([
                        'cp_claim' => 'Elemen tidak dapat dilepas karena sudah memiliki tugas/penilaian di kelas ini. Hubungi Admin jika perlu pemindahan guru.',
                    ]);
                }
            }

            $existing->delete();
        });
    }

    /**
     * Migrasi idempoten data LearningElement & LearningObjective lama ke struktur CP-TP baru
     * tanpa menebak data ambigu dan tanpa menghapus tabel/relasi lama.
     */
    public function migrateLegacyCurriculumSafely(?int $onlyGuruId = null, ?int $onlyMapelId = null): array
    {
        $setting = AppSetting::current();
        $academicYear = $setting->academic_year ?? '2026/2027';
        $activeSemester = $setting->active_semester ?? 'GANJIL';

        $elemQuery = LearningElement::query();
        if ($onlyGuruId) {
            $elemQuery->where('id_guru', $onlyGuruId);
        }
        if ($onlyMapelId) {
            $elemQuery->where('id_mapel', $onlyMapelId);
        }

        $elements = $elemQuery->orderBy('id_element')->get();
        $migratedCps = 0;
        $linkedTps = 0;
        $ambiguousTps = [];

        foreach ($elements as $idx => $el) {
            if (!$el->id_guru || !$el->id_mapel) {
                continue;
            }

            $cp = CurriculumCp::firstOrCreate(
                ['legacy_element_id' => $el->id_element],
                [
                    'id_guru' => $el->id_guru,
                    'id_mapel' => $el->id_mapel,
                    'academic_year' => $academicYear,
                    'semester' => $activeSemester,
                    'kode_cp' => 'CP-' . ($idx + 1),
                    'judul_cp' => $el->nama_elemen ?: ('Capaian Pembelajaran ' . ($idx + 1)),
                    'deskripsi_cp' => $el->deskripsi_cp ?: ($el->nama_elemen ?: '-'),
                    'sumber_acuan' => 'Migrasi Perangkat Sebelumnya',
                    'urutan' => $idx + 1,
                    'status' => 'AKTIF',
                ]
            );

            if ($cp->wasRecentlyCreated) {
                $migratedCps++;
            }

            // Hubungkan TP yang memiliki relasi eksplisit ke element ini (langsung atau via ATP)
            $tps = LearningObjective::with('atp')
                ->whereNull('id_cp')
                ->where(function ($q) use ($el) {
                    $q->where('id_element', $el->id_element)
                        ->orWhereHas('atp', fn ($aq) => $aq->where('id_element', $el->id_element));
                })
                ->orderBy('id_tp')
                ->get();

            foreach ($tps as $tpIdx => $tp) {
                if ($tp->id_guru && (int) $tp->id_guru !== (int) $el->id_guru) {
                    $ambiguousTps[] = $tp->id_tp;
                    continue;
                }

                $tp->update([
                    'id_cp' => $cp->id_cp,
                    'id_guru' => $tp->id_guru ?: $el->id_guru,
                    'id_mapel' => $tp->id_mapel ?: $el->id_mapel,
                    'academic_year' => $tp->academic_year ?: $academicYear,
                    'urutan' => $tpIdx + 1,
                    'target_penilaian_sumatif' => $tp->target_penilaian_sumatif ?: 1,
                ]);

                // Pastikan minimal ada 1 slot draft default jika belum punya slot sama sekali
                if ($tp->slots()->count() === 0) {
                    TpAssessmentSlot::create([
                        'id_tp' => $tp->id_tp,
                        'urutan' => 1,
                        'judul' => 'Tugas 1',
                        'instruksi' => 'Kerjakan bukti ketercapaian untuk ' . $tp->kode_tp,
                        'fungsi_asesmen' => 'SUMATIF',
                        'jenis_kegiatan' => 'TUGAS',
                        'bentuk_bukti' => 'UPLOAD_FILE',
                        'wajib_urut' => true,
                        'max_file_mb' => 20,
                        'allowed_ext' => self::DEFAULT_ALLOWED_EXT,
                    ]);
                }

                $linkedTps++;
            }
        }

        // Catat TP yang belum punya id_cp karena data guru/mapel/elemen ambigu (tidak ditebak berdasarkan urutan ID)
        $unlinkedQuery = LearningObjective::whereNull('id_cp');
        if ($onlyGuruId) {
            $unlinkedQuery->where('id_guru', $onlyGuruId);
        }
        if ($onlyMapelId) {
            $unlinkedQuery->where('id_mapel', $onlyMapelId);
        }
        $unlinkedIds = $unlinkedQuery->pluck('id_tp')->all();

        return [
            'migrated_cps' => $migratedCps,
            'linked_tps' => $linkedTps,
            'ambiguous_tp_ids' => array_values(array_unique(array_merge($ambiguousTps, $unlinkedIds))),
        ];
    }

    /**
     * Ringkasan kelengkapan perangkat pembelajaran (CP & TP) per mapel beserta kelas & guru pengajarnya.
     */
    public function getSubjectCompletionSummary(string $academicYear, string $semester, ?\Illuminate\Support\Collection $subjects = null): array
    {
        $subjects = $subjects ?? \App\Models\Subject::where('is_active', true)
            ->orderByRaw("CASE tingkat WHEN 'X' THEN 1 WHEN 'XI' THEN 2 WHEN 'XII' THEN 3 ELSE 4 END")
            ->orderBy('kategori_mapel')
            ->orderBy('nama_mapel')
            ->get(['id_mapel', 'nama_mapel', 'cp_fase_umum', 'kategori_mapel', 'tingkat']);

        $cpStats = \App\Models\CurriculumCp::query()
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->withCount('tps')
            ->get()
            ->groupBy('id_mapel');

        $classAllocations = \App\Models\ClassSubject::with([
            'clas:id_kelas,nama_kelas,tingkat,is_active',
            'guruMutlak:id_guru,nama_guru,no_wa',
        ])->get()->groupBy('id_mapel');

        $teacherMapelRows = \Illuminate\Support\Facades\DB::table('teacher_subjects')
            ->join('teachers', 'teachers.id_guru', '=', 'teacher_subjects.id_guru')
            ->where('teachers.is_active', true)
            ->select('teacher_subjects.id_mapel', 'teachers.id_guru', 'teachers.nama_guru', 'teachers.no_wa')
            ->get()
            ->groupBy('id_mapel');

        return $subjects->map(function ($s) use ($cpStats, $classAllocations, $teacherMapelRows) {
            $cpsForMapel = $cpStats->get($s->id_mapel, collect());
            $cpCount = $cpsForMapel->count();
            $tpCount = (int) $cpsForMapel->sum('tps_count');

            $allocs = $classAllocations->get($s->id_mapel, collect())
                ->filter(fn ($a) => $a->clas && $a->clas->is_active);

            $classes = $allocs->map(fn ($a) => [
                'id_kelas'   => $a->clas->id_kelas,
                'nama_kelas' => $a->clas->nama_kelas,
                'tingkat'    => $a->clas->tingkat,
                'guru_nama'  => $a->guruMutlak?->nama_guru,
                'guru_wa'    => $a->guruMutlak?->no_wa,
            ])->values()->all();

            $teachers = collect();
            foreach ($allocs as $a) {
                if ($a->guruMutlak) {
                    $teachers->put($a->guruMutlak->id_guru, [
                        'id_guru'   => $a->guruMutlak->id_guru,
                        'nama_guru' => $a->guruMutlak->nama_guru,
                        'no_wa'     => $a->guruMutlak->no_wa,
                    ]);
                }
            }
            if ($teachers->isEmpty()) {
                foreach ($teacherMapelRows->get($s->id_mapel, collect()) as $tm) {
                    $teachers->put($tm->id_guru, [
                        'id_guru'   => $tm->id_guru,
                        'nama_guru' => $tm->nama_guru,
                        'no_wa'     => $tm->no_wa,
                    ]);
                }
            }

            return [
                'id_mapel'       => $s->id_mapel,
                'nama_mapel'     => $s->nama_mapel,
                'tingkat'        => $s->tingkat ?: '-',
                'kategori_mapel' => $s->kategori_mapel,
                'has_cp_fase'    => !empty(trim((string) $s->cp_fase_umum)),
                'cp_count'       => $cpCount,
                'tp_count'       => $tpCount,
                'is_empty'       => $cpCount === 0,
                'classes'        => $classes,
                'teachers'       => $teachers->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * Ekstrak grade/tingkat kelas (mis. X, XI, XII) dari kolom tingkat atau prefix nama_kelas.
     */
    public function resolveClassGrade(?Clas $clas): string
    {
        if (!$clas) {
            return '';
        }

        $tingkat = strtoupper(trim((string) $clas->tingkat));
        if ($tingkat !== '') {
            return $tingkat;
        }

        if (preg_match('/^\s*(XII|XI|X|\d+)\b/i', (string) $clas->nama_kelas, $matches)) {
            return strtoupper($matches[1]);
        }

        return '';
    }

    /**
     * Ambil ID kelas aktif lain di grade & mapel yang sama yang juga diampu guru tersebut.
     *
     * @return int[]
     */
    public function getSameGradeSiblingClassIds(int $idGuru, int $idKelasSumber, int $idMapel): array
    {
        $sourceClass = Clas::find($idKelasSumber);
        $sourceGrade = $this->resolveClassGrade($sourceClass);
        if ($sourceGrade === '') {
            return [];
        }

        $timetableClassSubjectIds = Timetable::where('id_guru', $idGuru)
            ->pluck('id_class_subject')
            ->all();

        $allocations = ClassSubject::with('clas:id_kelas,nama_kelas,tingkat,is_active')
            ->where('id_mapel', $idMapel)
            ->where('id_kelas', '!=', $idKelasSumber)
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->where(function ($query) use ($idGuru, $timetableClassSubjectIds) {
                $query->where('id_guru_mutlak', $idGuru);
                if (!empty($timetableClassSubjectIds)) {
                    $query->orWhereIn('id_class_subject', $timetableClassSubjectIds);
                }
            })
            ->get();

        return $allocations
            ->filter(fn ($cs) => $this->resolveClassGrade($cs->clas) === $sourceGrade)
            ->pluck('id_kelas')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Verifikasi kepemilikan Elemen/CP di kelas saudara tanpa menggagalkan proses salin kelas utama.
     */
    public function tryClaimCpForClassSilently(int $idCp, int $idKelas, int $idGuru): bool
    {
        try {
            $this->ensureTeacherCanUseCpInClass($idCp, $idKelas, $idGuru);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Mengevaluasi 3 syarat penuntasan guru pada satu TP di satu kelas:
     * 1) Minimal 1 materi tertaut/diunggah pada TP
     * 2) Minimal 1 pertemuan KBM (AKTIF/SELESAI) yang memilih TP ini di kelas tersebut
     * 3) Minimal 1 penilaian siswa (DINILAI) pada TP ini di kelas tersebut
     */
    public function evaluateTeacherTpCompletion(LearningObjective $tp, int $idKelas): array
    {
        $idTp = (int) $tp->id_tp;

        $materialCount = (int) DB::table('tp_materials')
            ->where('id_tp', $idTp)
            ->count();

        $meetingCount = (int) KbmSession::where('id_kelas', $idKelas)
            ->where('id_tp', $idTp)
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->count();

        $singleTpSubmissionIds = AssignmentSubmission::query()
            ->join('assignments', 'assignments.id_tugas', '=', 'assignment_submissions.id_tugas')
            ->where('assignments.id_kelas', $idKelas)
            ->where('assignments.id_tp', $idTp)
            ->where('assignment_submissions.status', 'DINILAI')
            ->whereNotNull('assignment_submissions.nilai')
            ->pluck('assignment_submissions.id_pengumpulan');

        $crossTpSubmissionIds = SubmissionTpScore::query()
            ->join('assignment_submissions', 'assignment_submissions.id_pengumpulan', '=', 'submission_tp_scores.id_pengumpulan')
            ->join('assignments', 'assignments.id_tugas', '=', 'assignment_submissions.id_tugas')
            ->where('assignments.id_kelas', $idKelas)
            ->where('submission_tp_scores.id_tp', $idTp)
            ->whereNotNull('submission_tp_scores.nilai')
            ->pluck('assignment_submissions.id_pengumpulan');

        $gradedCount = $singleTpSubmissionIds->merge($crossTpSubmissionIds)->unique()->count();

        return $this->buildTeacherTpProgressArray($materialCount, $meetingCount, $gradedCount);
    }

    /**
     * Mengecek apakah guru sudah boleh melanjutkan ke TP target pada suatu kelas.
     * Semua TP aktif dengan urutan lebih kecil pada CP yang sama wajib memenuhi 3 syarat.
     */
    public function checkTeacherCanAdvanceToTp(LearningObjective $tp, int $idKelas): array
    {
        if (!$tp->id_cp || ($tp->status_tp ?? 'AKTIF') === 'NONAKTIF') {
            return [
                'unlocked' => true,
                'blocking_tp_id' => null,
                'blocking_tp_kode' => null,
                'missing' => [],
                'reason' => null,
            ];
        }

        $precedingTps = LearningObjective::where('id_cp', $tp->id_cp)
            ->where(function ($q) {
                $q->whereNull('status_tp')->orWhere('status_tp', '!=', 'NONAKTIF');
            })
            ->where('urutan', '<', (int) ($tp->urutan ?? 1))
            ->orderBy('urutan')
            ->orderBy('id_tp')
            ->get();

        foreach ($precedingTps as $prevTp) {
            $eval = $this->evaluateTeacherTpCompletion($prevTp, $idKelas);
            if (!$eval['is_complete']) {
                return [
                    'unlocked' => false,
                    'blocking_tp_id' => (int) $prevTp->id_tp,
                    'blocking_tp_kode' => $prevTp->kode_tp,
                    'missing' => $eval['missing'],
                    'reason' => "Belum dapat melanjutkan ke {$tp->kode_tp}: TP {$prevTp->kode_tp} wajib memenuhi syarat (" . implode(', ', $eval['missing']) . ').',
                ];
            }
        }

        return [
            'unlocked' => true,
            'blocking_tp_id' => null,
            'blocking_tp_kode' => null,
            'missing' => [],
            'reason' => null,
        ];
    }

    /**
     * Mengambil peta progres + status kunci setiap TP untuk daftar CP pada satu kelas (batch query).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTeacherTpProgressMapForCpList(Collection $cps, int $idKelas): array
    {
        $allTpIds = $cps->flatMap(fn ($cp) => $cp->tps->pluck('id_tp'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($allTpIds->isEmpty()) {
            return [];
        }

        $materialCounts = DB::table('tp_materials')
            ->select('id_tp', DB::raw('COUNT(*) as cnt'))
            ->whereIn('id_tp', $allTpIds)
            ->groupBy('id_tp')
            ->pluck('cnt', 'id_tp');

        $meetingCounts = KbmSession::query()
            ->select('id_tp', DB::raw('COUNT(*) as cnt'))
            ->where('id_kelas', $idKelas)
            ->whereIn('id_tp', $allTpIds)
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->groupBy('id_tp')
            ->pluck('cnt', 'id_tp');

        $singleGradedRows = AssignmentSubmission::query()
            ->join('assignments', 'assignments.id_tugas', '=', 'assignment_submissions.id_tugas')
            ->select('assignments.id_tp as tp_id', 'assignment_submissions.id_pengumpulan')
            ->where('assignments.id_kelas', $idKelas)
            ->whereIn('assignments.id_tp', $allTpIds)
            ->where('assignment_submissions.status', 'DINILAI')
            ->whereNotNull('assignment_submissions.nilai')
            ->get();

        $crossGradedRows = SubmissionTpScore::query()
            ->join('assignment_submissions', 'assignment_submissions.id_pengumpulan', '=', 'submission_tp_scores.id_pengumpulan')
            ->join('assignments', 'assignments.id_tugas', '=', 'assignment_submissions.id_tugas')
            ->select('submission_tp_scores.id_tp as tp_id', 'assignment_submissions.id_pengumpulan')
            ->where('assignments.id_kelas', $idKelas)
            ->whereIn('submission_tp_scores.id_tp', $allTpIds)
            ->whereNotNull('submission_tp_scores.nilai')
            ->get();

        $gradedSubmissionSets = [];
        foreach ($singleGradedRows->concat($crossGradedRows) as $row) {
            $tpKey = (int) $row->tp_id;
            $gradedSubmissionSets[$tpKey][(int) $row->id_pengumpulan] = true;
        }

        $result = [];

        foreach ($cps as $cp) {
            $sortedTps = $cp->tps
                ->filter(fn ($tp) => ($tp->status_tp ?? 'AKTIF') !== 'NONAKTIF')
                ->sortBy([
                    ['urutan', 'asc'],
                    ['id_tp', 'asc'],
                ])
                ->values();

            $firstIncompleteBlocker = null;
            $currentUrutanGroup = null;
            $pendingBlockerInGroup = null;

            foreach ($sortedTps as $tp) {
                $idTp = (int) $tp->id_tp;
                $urutan = (int) ($tp->urutan ?? 1);

                if ($currentUrutanGroup !== $urutan) {
                    if ($pendingBlockerInGroup !== null && $firstIncompleteBlocker === null) {
                        $firstIncompleteBlocker = $pendingBlockerInGroup;
                    }
                    $currentUrutanGroup = $urutan;
                    $pendingBlockerInGroup = null;
                }

                $matCount = (int) ($materialCounts[$idTp] ?? 0);
                $meetCount = (int) ($meetingCounts[$idTp] ?? 0);
                $gradeCount = count($gradedSubmissionSets[$idTp] ?? []);

                $progress = $this->buildTeacherTpProgressArray($matCount, $meetCount, $gradeCount);

                $gateUnlocked = $firstIncompleteBlocker === null;
                $progress['gate_unlocked'] = $gateUnlocked;
                $progress['blocking_tp_id'] = $gateUnlocked ? null : $firstIncompleteBlocker['id_tp'];
                $progress['blocking_tp_kode'] = $gateUnlocked ? null : $firstIncompleteBlocker['kode_tp'];
                $progress['gate_reason'] = $gateUnlocked
                    ? null
                    : "Belum dapat dilanjutkan sebelum {$firstIncompleteBlocker['kode_tp']} memenuhi syarat: " . implode(', ', $firstIncompleteBlocker['missing']) . '.';

                $result[$idTp] = $progress;

                if (!$progress['is_complete'] && $pendingBlockerInGroup === null) {
                    $pendingBlockerInGroup = [
                        'id_tp' => $idTp,
                        'kode_tp' => $tp->kode_tp,
                        'missing' => $progress['missing'],
                    ];
                }
            }

            // TP NONAKTIF tetap mendapat objek progres aman jika tampil di UI
            foreach ($cp->tps->filter(fn ($tp) => ($tp->status_tp ?? 'AKTIF') === 'NONAKTIF') as $tp) {
                $idTp = (int) $tp->id_tp;
                $matCount = (int) ($materialCounts[$idTp] ?? 0);
                $meetCount = (int) ($meetingCounts[$idTp] ?? 0);
                $gradeCount = count($gradedSubmissionSets[$idTp] ?? []);
                $progress = $this->buildTeacherTpProgressArray($matCount, $meetCount, $gradeCount);
                $progress['gate_unlocked'] = true;
                $progress['blocking_tp_id'] = null;
                $progress['blocking_tp_kode'] = null;
                $progress['gate_reason'] = null;
                $result[$idTp] = $progress;
            }
        }

        return $result;
    }

    /**
     * Laporan rekapitulasi pencapaian TP per guru untuk evaluasi Admin.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTeacherAchievementReport(string $academicYear, string $semester): array
    {
        $teachers = Teacher::where('is_active', true)
            ->orderBy('nama_guru')
            ->get(['id_guru', 'nama_guru', 'kode_guru']);

        if ($teachers->isEmpty()) {
            return [];
        }

        $allocations = ClassSubject::with([
            'clas:id_kelas,nama_kelas,tingkat,is_active',
            'subject:id_mapel,nama_mapel',
        ])
            ->whereHas('clas', fn ($q) => $q->where('is_active', true))
            ->get();

        $timetableGuruMap = Timetable::select('id_class_subject', 'id_guru')
            ->get()
            ->groupBy('id_class_subject')
            ->map(fn ($rows) => $rows->pluck('id_guru')->map(fn ($id) => (int) $id)->unique()->values()->all());

        // Bangun daftar (id_kelas, id_mapel) yang diampu setiap guru
        $teacherAllocations = [];
        foreach ($allocations as $cs) {
            $guruIds = [];
            if ($cs->id_guru_mutlak) {
                $guruIds[] = (int) $cs->id_guru_mutlak;
            }
            foreach ($timetableGuruMap->get($cs->id_class_subject, []) as $gid) {
                $guruIds[] = $gid;
            }
            foreach (array_unique($guruIds) as $gid) {
                $teacherAllocations[$gid][$cs->id_kelas . '-' . $cs->id_mapel] = $cs;
            }
        }

        $cps = CurriculumCp::with([
            'tps' => fn ($q) => $q->where(function ($sub) {
                $sub->whereNull('status_tp')->orWhere('status_tp', '!=', 'NONAKTIF');
            })->orderBy('urutan')->orderBy('id_tp'),
        ])
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->orderBy('urutan')
            ->get();

        $cpsByMapel = $cps->groupBy('id_mapel');
        $allTpIds = $cps->flatMap(fn ($cp) => $cp->tps->pluck('id_tp'))->map(fn ($id) => (int) $id)->unique()->values();
        $allCpIds = $cps->pluck('id_cp')->unique()->values();

        $cpOwnerMap = $allCpIds->isNotEmpty()
            ? CpClassTeacher::whereIn('id_cp', $allCpIds)
                ->get(['id_cp', 'id_kelas', 'id_guru'])
                ->mapWithKeys(fn ($row) => [$row->id_cp . '-' . $row->id_kelas => (int) $row->id_guru])
                ->all()
            : [];

        $materialCounts = $allTpIds->isNotEmpty()
            ? DB::table('tp_materials')
                ->select('id_tp', DB::raw('COUNT(*) as cnt'))
                ->whereIn('id_tp', $allTpIds)
                ->groupBy('id_tp')
                ->pluck('cnt', 'id_tp')
                ->all()
            : [];

        $meetingCounts = $allTpIds->isNotEmpty()
            ? KbmSession::query()
                ->select('id_tp', 'id_kelas', DB::raw('COUNT(*) as cnt'))
                ->whereIn('id_tp', $allTpIds)
                ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
                ->groupBy('id_tp', 'id_kelas')
                ->get()
                ->mapWithKeys(fn ($row) => [$row->id_tp . '-' . $row->id_kelas => (int) $row->cnt])
                ->all()
            : [];

        $gradedPairs = [];
        if ($allTpIds->isNotEmpty()) {
            $singleRows = AssignmentSubmission::query()
                ->join('assignments', 'assignments.id_tugas', '=', 'assignment_submissions.id_tugas')
                ->select('assignments.id_tp as tp_id', 'assignments.id_kelas as kelas_id', 'assignment_submissions.id_pengumpulan')
                ->whereIn('assignments.id_tp', $allTpIds)
                ->where('assignment_submissions.status', 'DINILAI')
                ->whereNotNull('assignment_submissions.nilai')
                ->get();

            $crossRows = SubmissionTpScore::query()
                ->join('assignment_submissions', 'assignment_submissions.id_pengumpulan', '=', 'submission_tp_scores.id_pengumpulan')
                ->join('assignments', 'assignments.id_tugas', '=', 'assignment_submissions.id_tugas')
                ->select('submission_tp_scores.id_tp as tp_id', 'assignments.id_kelas as kelas_id', 'assignment_submissions.id_pengumpulan')
                ->whereIn('submission_tp_scores.id_tp', $allTpIds)
                ->whereNotNull('submission_tp_scores.nilai')
                ->get();

            foreach ($singleRows->concat($crossRows) as $row) {
                $key = $row->tp_id . '-' . $row->kelas_id;
                $gradedPairs[$key][(int) $row->id_pengumpulan] = true;
            }
        }

        $report = [];
        foreach ($teachers as $teacher) {
            $idGuru = (int) $teacher->id_guru;
            $allocs = array_values($teacherAllocations[$idGuru] ?? []);

            $totalTarget = 0;
            $materiDone = 0;
            $pertemuanDone = 0;
            $penilaianDone = 0;
            $tpTuntas = 0;
            $details = [];

            foreach ($allocs as $cs) {
                $idKelas = (int) $cs->id_kelas;
                $idMapel = (int) $cs->id_mapel;
                $mapelCps = $cpsByMapel->get($idMapel, collect());

                $classTarget = 0;
                $classMateri = 0;
                $classPertemuan = 0;
                $classPenilaian = 0;
                $classTuntas = 0;

                foreach ($mapelCps as $cp) {
                    if (($cp->is_global === false || $cp->is_global === 0) && (int) $cp->id_guru !== $idGuru) {
                        continue;
                    }
                    $claimKey = $cp->id_cp . '-' . $idKelas;
                    if (array_key_exists($claimKey, $cpOwnerMap) && $cpOwnerMap[$claimKey] !== $idGuru) {
                        continue;
                    }

                    foreach ($cp->tps as $tp) {
                        $idTp = (int) $tp->id_tp;
                        $pairKey = $idTp . '-' . $idKelas;

                        $hasMat = ((int) ($materialCounts[$idTp] ?? 0)) >= 1;
                        $hasMeet = ((int) ($meetingCounts[$pairKey] ?? 0)) >= 1;
                        $hasGrade = count($gradedPairs[$pairKey] ?? []) >= 1;

                        $classTarget++;
                        if ($hasMat) {
                            $classMateri++;
                        }
                        if ($hasMeet) {
                            $classPertemuan++;
                        }
                        if ($hasGrade) {
                            $classPenilaian++;
                        }
                        if ($hasMat && $hasMeet && $hasGrade) {
                            $classTuntas++;
                        }
                    }
                }

                $totalTarget += $classTarget;
                $materiDone += $classMateri;
                $pertemuanDone += $classPertemuan;
                $penilaianDone += $classPenilaian;
                $tpTuntas += $classTuntas;

                $details[] = [
                    'id_kelas' => $idKelas,
                    'nama_kelas' => $cs->clas?->nama_kelas ?? 'Kelas',
                    'id_mapel' => $idMapel,
                    'nama_mapel' => $cs->subject?->nama_mapel ?? 'Mapel',
                    'total_tp' => $classTarget,
                    'materi_done' => $classMateri,
                    'pertemuan_done' => $classPertemuan,
                    'penilaian_done' => $classPenilaian,
                    'tp_tuntas' => $classTuntas,
                    'progress_pct' => $classTarget > 0 ? round(($classTuntas / $classTarget) * 100, 1) : 0.0,
                ];
            }

            $progressPct = $totalTarget > 0 ? round(($tpTuntas / $totalTarget) * 100, 1) : 0.0;
            $criteriaScorePct = $totalTarget > 0
                ? round((($materiDone + $pertemuanDone + $penilaianDone) / ($totalTarget * 3)) * 100, 1)
                : 0.0;

            $predikat = match (true) {
                $totalTarget === 0 => 'Belum Ada Target TP',
                $progressPct >= 85 => 'Sangat Baik',
                $progressPct >= 65 => 'Baik',
                $progressPct >= 40 => 'Cukup',
                default => 'Perlu Pembinaan',
            };

            $report[] = [
                'id_guru' => $idGuru,
                'nama_guru' => $teacher->nama_guru,
                'kode_guru' => $teacher->kode_guru,
                'total_kelas_mapel' => count($allocs),
                'total_tp_target' => $totalTarget,
                'materi_done' => $materiDone,
                'pertemuan_done' => $pertemuanDone,
                'penilaian_done' => $penilaianDone,
                'tp_tuntas' => $tpTuntas,
                'progress_pct' => $progressPct,
                'criteria_score_pct' => $criteriaScorePct,
                'predikat' => $predikat,
                'details' => $details,
            ];
        }

        usort($report, function ($a, $b) {
            if ($a['total_tp_target'] === 0 && $b['total_tp_target'] > 0) {
                return 1;
            }
            if ($b['total_tp_target'] === 0 && $a['total_tp_target'] > 0) {
                return -1;
            }
            if ($b['progress_pct'] !== $a['progress_pct']) {
                return $b['progress_pct'] <=> $a['progress_pct'];
            }
            return strcmp((string) $a['nama_guru'], (string) $b['nama_guru']);
        });

        return $report;
    }

    protected function buildTeacherTpProgressArray(int $materialCount, int $meetingCount, int $gradedCount): array
    {
        $hasMaterial = $materialCount >= 1;
        $hasMeeting = $meetingCount >= 1;
        $hasGrading = $gradedCount >= 1;

        $missing = [];
        if (!$hasMaterial) {
            $missing[] = 'Minimal 1 materi diunggah';
        }
        if (!$hasMeeting) {
            $missing[] = 'Minimal 1 pertemuan KBM';
        }
        if (!$hasGrading) {
            $missing[] = 'Minimal 1 penilaian siswa';
        }

        return [
            'material_count' => $materialCount,
            'meeting_count' => $meetingCount,
            'graded_count' => $gradedCount,
            'has_material' => $hasMaterial,
            'has_meeting' => $hasMeeting,
            'has_grading' => $hasGrading,
            'criteria_done' => ($hasMaterial ? 1 : 0) + ($hasMeeting ? 1 : 0) + ($hasGrading ? 1 : 0),
            'criteria_total' => 3,
            'is_complete' => $hasMaterial && $hasMeeting && $hasGrading,
            'missing' => $missing,
        ];
    }
}
