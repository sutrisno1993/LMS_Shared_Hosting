<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Bab;
use App\Models\ClassSubject;
use App\Models\Student;
use App\Models\StudentAssessmentScore;
use App\Models\Timetable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherExcelGradeImportService
{
    public function __construct(
        protected GradingService $gradingService,
        protected CpTpLearningService $cpTpService
    ) {
    }

    /**
     * Impor nilai multi-TP (dan opsional STS/SAS) hasil pratinjau Excel guru untuk kelas & mapel tertentu.
     * - Menggabungkan & memperbarui entri INPUT_GURU per TP berdasarkan judul penilaian agar aman untuk susulan.
     * - Sel kosong (null) diabaikan dan tidak menimpa nilai yang sudah ada; nilai 0 tetap sah disimpan.
     */
    public function importForClassSubject(User $user, array $payload): array
    {
        $idKelas = (int) $payload['id_kelas'];
        $idMapel = (int) $payload['id_mapel'];
        $this->assertTeachesClassSubject((int) $user->id_guru, $idKelas, $idMapel);

        $setting = AppSetting::current();
        $academicYear = (string) ($setting->academic_year ?? '2026/2027');
        $semester = (string) ($setting->active_semester ?? 'GANJIL');

        $tpMatrix = $this->gradingService->calculateClassTpMatrix($idKelas, $idMapel, $academicYear, $semester);
        $validTpsById = collect($tpMatrix['tps'] ?? [])->keyBy(fn ($tp) => (int) $tp['id_tp']);

        $requestedTpIds = collect($payload['tp_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        foreach ($requestedTpIds as $tpId) {
            if (!$validTpsById->has($tpId)) {
                throw ValidationException::withMessages([
                    'tp_ids' => "TP #{$tpId} tidak terdaftar pada kelas, mata pelajaran, atau semester aktif ini.",
                ]);
            }
        }

        $studentsById = Student::where('id_kelas', $idKelas)->get()->keyBy(fn ($s) => (int) $s->id_siswa);
        $studentsByNis = $studentsById->keyBy(fn ($s) => trim((string) $s->nis));

        $validatedRows = $this->normalizeAndValidateRows(
            $payload['rows'] ?? [],
            $studentsById,
            $studentsByNis,
            $validTpsById
        );

        if (empty($validatedRows['has_any_score'])) {
            throw ValidationException::withMessages([
                'rows' => 'Tidak ada nilai angka valid (0–100) yang terdeteksi untuk disimpan.',
            ]);
        }

        $titleBase = trim((string) ($payload['judul_penilaian'] ?? ''));
        if ($titleBase === '') {
            $titleBase = 'Penilaian Sumatif (Upload Excel)';
        }
        $titleBase = mb_substr($titleBase, 0, 180);

        return DB::transaction(function () use (
            $user,
            $idKelas,
            $idMapel,
            $academicYear,
            $semester,
            $titleBase,
            $validTpsById,
            $validatedRows
        ) {
            $tpUpdatedCount = 0;
            $tpScoresSaved = 0;
            $stsSaved = 0;
            $sasSaved = 0;

            foreach ($validatedRows['tp_scores_by_tp'] as $tpId => $studentScores) {
                if (empty($studentScores)) {
                    continue;
                }

                $tpInfo = $validTpsById->get((int) $tpId);
                if (!empty($tpInfo['id_cp'])) {
                    $this->cpTpService->ensureTeacherCanUseCpInClass(
                        (int) $tpInfo['id_cp'],
                        $idKelas,
                        (int) $user->id_guru
                    );
                }
                $kodeTp = trim((string) ($tpInfo['kode_tp'] ?? "TP-{$tpId}"));
                $assignmentTitle = str_contains(mb_strtolower($titleBase), mb_strtolower($kodeTp))
                    ? mb_substr($titleBase, 0, 255)
                    : mb_substr("{$titleBase} - {$kodeTp}", 0, 255);

                $assignment = $this->findOrCreateExcelAssignment(
                    idKelas: $idKelas,
                    idMapel: $idMapel,
                    idTp: (int) $tpId,
                    idGuru: (int) $user->id_guru,
                    academicYear: $academicYear,
                    semester: $semester,
                    judul: $assignmentTitle
                );

                foreach ($studentScores as $idSiswa => $score) {
                    $intScore = (int) round((float) $score);
                    $this->upsertSubmissionScore($assignment, (int) $idSiswa, $intScore, (int) $user->id_guru);
                    $tpScoresSaved++;
                }

                $tpUpdatedCount++;
            }

            if (!empty($validatedRows['sts_scores'])) {
                $stsSaved = $this->upsertExamAssessmentScores(
                    idKelas: $idKelas,
                    idMapel: $idMapel,
                    idGuru: (int) $user->id_guru,
                    tipe: 'STS',
                    scoresByStudent: $validatedRows['sts_scores']
                );
            }

            if (!empty($validatedRows['sas_scores'])) {
                $sasSaved = $this->upsertExamAssessmentScores(
                    idKelas: $idKelas,
                    idMapel: $idMapel,
                    idGuru: (int) $user->id_guru,
                    tipe: 'SAS',
                    scoresByStudent: $validatedRows['sas_scores']
                );
            }

            return [
                'tp_updated_count' => $tpUpdatedCount,
                'tp_scores_saved' => $tpScoresSaved,
                'sts_scores_saved' => $stsSaved,
                'sas_scores_saved' => $sasSaved,
            ];
        });
    }

    protected function assertTeachesClassSubject(int $idGuru, int $idKelas, int $idMapel): void
    {
        $csIds = ClassSubject::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->pluck('id_class_subject');

        if ($csIds->isEmpty()) {
            abort(404, 'Alokasi kelas dan mata pelajaran tidak ditemukan.');
        }

        $isMutlak = ClassSubject::whereIn('id_class_subject', $csIds)
            ->where('id_guru_mutlak', $idGuru)
            ->exists();

        $inTimetable = Timetable::whereIn('id_class_subject', $csIds)
            ->where('id_guru', $idGuru)
            ->exists();

        if (!$isMutlak && !$inTimetable) {
            abort(403, 'Anda tidak mengampu kelas dan mata pelajaran ini.');
        }
    }

    protected function normalizeAndValidateRows(
        array $rows,
        $studentsById,
        $studentsByNis,
        $validTpsById
    ): array {
        $tpScoresByTp = [];
        $stsScores = [];
        $sasScores = [];
        $hasAnyScore = false;

        foreach ($rows as $idx => $row) {
            $student = null;
            if (!empty($row['id_siswa'])) {
                $student = $studentsById->get((int) $row['id_siswa']);
            }
            if (!$student && isset($row['nis']) && trim((string) $row['nis']) !== '') {
                $student = $studentsByNis->get(trim((string) $row['nis']));
            }

            if (!$student) {
                throw ValidationException::withMessages([
                    'rows' => 'Baris #' . ($idx + 1) . ' tidak cocok dengan siswa aktif pada kelas terpilih.',
                ]);
            }

            $sid = (int) $student->id_siswa;
            $tpScores = is_array($row['tp_scores'] ?? null) ? $row['tp_scores'] : [];

            foreach ($tpScores as $rawTpId => $rawScore) {
                $tpId = (int) $rawTpId;
                if (!$validTpsById->has($tpId)) {
                    throw ValidationException::withMessages([
                        'rows' => "Kolom TP #{$tpId} bukan bagian dari mapel & semester aktif.",
                    ]);
                }

                $parsed = $this->parseNullableScore($rawScore, "Baris {$student->nama_siswa} (TP)");
                if ($parsed !== null) {
                    $tpScoresByTp[$tpId][$sid] = $parsed;
                    $hasAnyScore = true;
                }
            }

            if (array_key_exists('sts', $row)) {
                $parsedSts = $this->parseNullableScore($row['sts'], "Baris {$student->nama_siswa} (STS)");
                if ($parsedSts !== null) {
                    $stsScores[$sid] = $parsedSts;
                    $hasAnyScore = true;
                }
            }

            if (array_key_exists('sas', $row)) {
                $parsedSas = $this->parseNullableScore($row['sas'], "Baris {$student->nama_siswa} (SAS)");
                if ($parsedSas !== null) {
                    $sasScores[$sid] = $parsedSas;
                    $hasAnyScore = true;
                }
            }
        }

        return [
            'has_any_score' => $hasAnyScore,
            'tp_scores_by_tp' => $tpScoresByTp,
            'sts_scores' => $stsScores,
            'sas_scores' => $sasScores,
        ];
    }

    protected function parseNullableScore(mixed $raw, string $contextLabel): ?float
    {
        if ($raw === null || $raw === '' || trim((string) $raw) === '' || trim((string) $raw) === '-') {
            return null;
        }

        if (!is_numeric($raw)) {
            throw ValidationException::withMessages([
                'rows' => "{$contextLabel}: nilai '{$raw}' bukan angka valid.",
            ]);
        }

        $num = (float) $raw;
        if ($num < 0 || $num > 100) {
            throw ValidationException::withMessages([
                'rows' => "{$contextLabel}: nilai {$num} harus berada di antara 0 sampai 100.",
            ]);
        }

        return $num;
    }

    protected function findOrCreateExcelAssignment(
        int $idKelas,
        int $idMapel,
        int $idTp,
        int $idGuru,
        string $academicYear,
        string $semester,
        string $judul
    ): Assignment {
        $existing = Assignment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('id_tp', $idTp)
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->where('fungsi_asesmen', 'SUMATIF')
            ->where('bentuk_bukti', 'INPUT_GURU')
            ->where('judul', $judul)
            ->first();

        if ($existing) {
            if ($existing->status !== 'SELESAI' && $existing->status !== 'AKTIF') {
                $existing->update(['status' => 'SELESAI']);
            }
            return $existing;
        }

        $nextSeq = (int) Assignment::where('id_tp', $idTp)
            ->where('id_kelas', $idKelas)
            ->max('urutan_tp') + 1;

        return Assignment::create([
            'id_slot' => null,
            'id_tp' => $idTp,
            'id_mapel' => $idMapel,
            'id_kelas' => $idKelas,
            'id_guru' => $idGuru,
            'academic_year' => $academicYear,
            'semester' => $semester,
            'urutan_tp' => $nextSeq,
            'judul' => $judul,
            'deskripsi' => 'Diunggah melalui Template Excel Multi-TP oleh guru.',
            'tipe' => 'HARIAN',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'ULANGAN_HARIAN',
            'bentuk_bukti' => 'INPUT_GURU',
            'wajib_urut' => false,
            'deadline_mode' => 'TANPA_BATAS',
            'has_deadline' => false,
            'deadline' => null,
            'allow_late_submit' => true,
            'max_file_mb' => 20,
            'allowed_ext' => CpTpLearningService::DEFAULT_ALLOWED_EXT,
            'status' => 'SELESAI',
        ]);
    }

    protected function upsertSubmissionScore(Assignment $assignment, int $idSiswa, int $score, int $idGuru): void
    {
        $now = now();
        $sub = AssignmentSubmission::where('id_tugas', $assignment->id_tugas)
            ->where('id_siswa', $idSiswa)
            ->lockForUpdate()
            ->first();

        if ($sub) {
            $sub->update([
                'status' => 'DINILAI',
                'nilai' => $score,
                'nilai_awal' => $sub->is_remedial ? $sub->nilai_awal : $score,
                'graded_at' => $now,
                'graded_by' => $idGuru,
            ]);
            return;
        }

        AssignmentSubmission::create([
            'id_tugas' => $assignment->id_tugas,
            'id_siswa' => $idSiswa,
            'file_path' => '',
            'file_name' => 'Upload Nilai Excel Guru',
            'file_type' => 'text/plain',
            'file_size' => 0,
            'catatan' => 'Diunggah dari Excel oleh guru',
            'submitted_at' => $now,
            'first_submitted_at' => $now,
            'status' => 'DINILAI',
            'nilai' => $score,
            'nilai_awal' => $score,
            'attempt_number' => 1,
            'graded_at' => $now,
            'graded_by' => $idGuru,
        ]);
    }

    protected function upsertExamAssessmentScores(
        int $idKelas,
        int $idMapel,
        int $idGuru,
        string $tipe,
        array $scoresByStudent
    ): int {
        $bab = Bab::where('id_mapel', $idMapel)->orderBy('urutan')->first();
        if (!$bab) {
            $bab = Bab::create([
                'id_mapel' => $idMapel,
                'nama_bab' => 'Pendahuluan / Asesmen Utama',
                'urutan' => 1,
                'semester' => AppSetting::current()->active_semester ?? 'GANJIL',
            ]);
        }

        $assessment = Assessment::where([
            'id_kelas' => $idKelas,
            'id_mapel' => $idMapel,
            'kategori' => 'SUMATIF',
            'bentuk_asesmen' => $tipe,
        ])->first();

        if (!$assessment) {
            $assessment = Assessment::create([
                'id_bab' => $bab->id_bab,
                'id_kelas' => $idKelas,
                'id_mapel' => $idMapel,
                'id_guru' => $idGuru,
                'nama_asesmen' => 'Sumatif ' . ($tipe === 'STS' ? 'Tengah' : 'Akhir') . ' Semester (' . $tipe . ')',
                'kategori' => 'SUMATIF',
                'bentuk_asesmen' => $tipe,
                'tanggal' => now()->toDateString(),
                'status' => 'SELESAI',
                'semester' => $bab->semester,
            ]);
        } elseif ($assessment->status !== 'SELESAI') {
            $assessment->status = 'SELESAI';
            $assessment->save();
        }

        $count = 0;
        foreach ($scoresByStudent as $idSiswa => $score) {
            StudentAssessmentScore::updateOrCreate(
                [
                    'id_assessment' => $assessment->id_assessment,
                    'id_siswa' => (int) $idSiswa,
                ],
                [
                    'nilai' => round((float) $score, 2),
                ]
            );
            $count++;
        }

        return $count;
    }
}
