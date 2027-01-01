<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\KbmSession;
use App\Models\LearningObjective;
use App\Models\ReportCard;
use App\Models\SchoolGradingConfig;
use App\Models\Student;
use App\Models\StudentAssessmentScore;
use App\Models\StudentAttendance;
use App\Models\Subject;
use App\Models\TpAssessmentSlot;
use App\Models\User;

class GradingService
{
    /**
     * Menghitung skor efektif dari sebuah submission dengan menghormati:
     * - Nilai kosong (null) != 0 (belum dinilai -> return null)
     * - Nilai 0 sah yang diberikan guru -> return 0.0 (ikut dihitung)
     * - Kebijakan remedial eksplisit sekolah tanpa menimpa histori nilai_awal / nilai_remedial
     */
    public function effectiveSubmissionScore(?AssignmentSubmission $sub, int $batasKktp = 75, string $remedialPolicy = 'BATAS_KKTP'): ?float
    {
        if (!$sub || $sub->status !== 'DINILAI' || $sub->nilai === null) {
            return null;
        }

        if ($sub->is_remedial && $sub->nilai_remedial !== null) {
            $awal = (float) ($sub->nilai_awal ?? $sub->nilai);
            $rem = (float) $sub->nilai_remedial;

            return match ($remedialPolicy) {
                'NILAI_TERAKHIR' => $rem,
                'RATA_RATA' => ($awal + $rem) / 2.0,
                default => $awal >= $batasKktp ? $awal : (float) min(max($awal, $rem), (float) $batasKktp),
            };
        }

        return (float) $sub->nilai;
    }

    /**
     * Mesin agregasi tunggal CP -> TP -> Bukti Sumatif & Aktivitas Formatif untuk (Kelas, Mapel, Periode).
     * - Formatif dipantau terpisah (0% kontribusi ke Nilai TP maupun Nilai Rapor).
     * - Sumatif dihitung rata-rata aritmetika tanpa bobot antar-slot di dalam TP.
     * - Rekap Mapel merata-ratakan Nilai TP secara langsung (bukan rata-rata CP) agar bobot TP tetap setara.
     */
    public function calculateClassTpMatrix(
        int $idKelas,
        int $idMapel,
        ?string $academicYear = null,
        ?string $semester = null,
        ?string $remedialPolicyOverride = null,
        ?int $idGuruOverride = null
    ): array {
        $setting = AppSetting::current();
        $academicYear = $academicYear ?: ($setting->academic_year ?? '2026/2027');
        $semester = $semester ?: ($setting->active_semester ?? 'GANJIL');

        $subject = Subject::find($idMapel);
        $defaultKkm = (int) ($subject?->kkm ?? $setting->default_kkm ?? 75);

        $endConfig = SchoolGradingConfig::where('tipe_rapor', 'AKHIR_SEMESTER')->where('is_active', true)->first();
        $remedialPolicy = $remedialPolicyOverride ?: ($endConfig?->kebijakan_remedial ?? 'BATAS_KKTP');

        $students = Student::where('id_kelas', $idKelas)->orderBy('nama_siswa')->get();

        $classTeacherIds = [];
        if (!$idGuruOverride) {
            $csRows = \App\Models\ClassSubject::where('id_kelas', $idKelas)
                ->where('id_mapel', $idMapel)
                ->get(['id_class_subject', 'id_guru_mutlak']);
            foreach ($csRows as $csRow) {
                if ($csRow->id_guru_mutlak) {
                    $classTeacherIds[] = (int) $csRow->id_guru_mutlak;
                }
            }
            if ($csRows->isNotEmpty()) {
                $ttGurus = \App\Models\Timetable::whereIn('id_class_subject', $csRows->pluck('id_class_subject'))
                    ->pluck('id_guru')
                    ->all();
                foreach ($ttGurus as $tg) {
                    $classTeacherIds[] = (int) $tg;
                }
            }
            $classTeacherIds = array_values(array_unique($classTeacherIds));
        }

        // CP & TP bersifat global per mapel; CP privat (is_global = false) hanya muncul jika diampu guru kelas ini
        $cps = CurriculumCp::with(['materials'])
            ->where('id_mapel', $idMapel)
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->when($idGuruOverride, fn ($q) => $q->where('id_guru', $idGuruOverride))
            ->when(!$idGuruOverride, function ($q) use ($classTeacherIds) {
                $q->where(function ($sub) use ($classTeacherIds) {
                    $sub->where('is_global', true)->orWhereNull('is_global');
                    if (!empty($classTeacherIds)) {
                        $sub->orWhereIn('id_guru', $classTeacherIds);
                    }
                });
            })
            ->orderBy('urutan')
            ->orderBy('id_cp')
            ->get();

        $cpIds = $cps->pluck('id_cp');

        // Ambil seluruh TP dalam lingkup mapel & periode ini
        $tps = LearningObjective::with(['slots', 'cp'])
            ->where(function ($q) use ($idMapel, $cpIds) {
                $q->where('id_mapel', $idMapel)
                    ->orWhereIn('id_cp', $cpIds)
                    ->orWhereHas('atp', fn ($aq) => $aq->where('id_mapel', $idMapel));
            })
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->when($idGuruOverride, fn ($q) => $q->where('id_guru', $idGuruOverride))
            ->orderBy('id_cp')
            ->orderBy('urutan')
            ->orderBy('id_tp')
            ->get()
            ->filter(function ($tp) use ($idGuruOverride, $classTeacherIds, $cpIds) {
                if ($idGuruOverride || empty($classTeacherIds)) {
                    return true;
                }
                if ($tp->cp && $tp->cp->is_global === false && !$cpIds->contains($tp->id_cp)) {
                    return false;
                }
                return true;
            })
            ->values();

        $tpIds = $tps->pluck('id_tp');

        // Ambil seluruh penugasan kelas (baik draft maupun dipublikasikan) pada kelas & mapel ini
        $allClassAssignments = Assignment::with(['submissions.tpScores', 'mappedTps'])
            ->where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where(function ($q) use ($academicYear) {
                $q->whereNull('academic_year')->orWhere('academic_year', $academicYear);
            })
            ->where(function ($q) use ($semester) {
                $q->whereNull('semester')->orWhere('semester', $semester);
            })
            ->when($idGuruOverride, fn ($q) => $q->where('id_guru', $idGuruOverride))
            ->where(function ($q) use ($tpIds) {
                $q->whereIn('id_tp', $tpIds)
                    ->orWhereHas('mappedTps', fn ($mq) => $mq->whereIn('learning_objectives.id_tp', $tpIds));
            })
            ->orderBy('urutan_tp')
            ->orderBy('id_tugas')
            ->get();

        $publishedStatuses = ['AKTIF', 'SELESAI', 'DITUTUP'];
        $publishedAssignments = $allClassAssignments->whereIn('status', $publishedStatuses)->values();

        // Legacy sumatif assessments (non-STS/SAS) yang terhubung ke assessment_tp — hanya dipakai bila TP belum punya slot assignment
        $legacyTpAssessments = Assessment::with(['scores', 'learningObjectives'])
            ->where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('kategori', 'SUMATIF')
            ->whereNotIn('bentuk_asesmen', ['STS', 'SAS', 'Sumatif Tengah Semester', 'Sumatif Akhir Semester'])
            ->where('status', 'SELESAI')
            ->whereHas('learningObjectives', fn ($q) => $q->whereIn('learning_objectives.id_tp', $tpIds))
            ->get();

        // Kelompokkan bukti sumatif & aktivitas formatif per TP
        $tpMeta = [];
        foreach ($tps as $tp) {
            $batasKktp = (int) ($tp->batas_kktp ?: $defaultKkm);
            $directSumatifPublished = $publishedAssignments
                ->where('id_tp', $tp->id_tp)
                ->where('is_cross_tp', false)
                ->where('fungsi_asesmen', 'SUMATIF')
                ->values();

            $crossSumatifPublished = $publishedAssignments
                ->where('is_cross_tp', true)
                ->where('fungsi_asesmen', 'SUMATIF')
                ->filter(fn ($a) => $a->mappedTps->contains('id_tp', $tp->id_tp))
                ->values();

            $formatifPublished = $publishedAssignments
                ->where('id_tp', $tp->id_tp)
                ->where('fungsi_asesmen', 'FORMATIF')
                ->values();

            $legacyForTp = ($directSumatifPublished->isEmpty() && $crossSumatifPublished->isEmpty())
                ? $legacyTpAssessments->filter(fn ($asm) => $asm->learningObjectives->contains('id_tp', $tp->id_tp))->values()
                : collect();

            $publishedSumatifCount = $directSumatifPublished->count() + $crossSumatifPublished->count() + $legacyForTp->count();
            $templateSumatifTarget = max(
                (int) ($tp->target_penilaian_sumatif ?: 1),
                $tp->slots->where('fungsi_asesmen', 'SUMATIF')->count()
            );
            $targetSumatif = max($templateSumatifTarget, $publishedSumatifCount);
            $isDeviceComplete = $publishedSumatifCount >= $templateSumatifTarget && $publishedSumatifCount > 0;

            $tpMeta[$tp->id_tp] = [
                'tp' => $tp,
                'batas_kktp' => $batasKktp,
                'direct_sumatif' => $directSumatifPublished,
                'cross_sumatif' => $crossSumatifPublished,
                'formatif' => $formatifPublished,
                'legacy_sumatif' => $legacyForTp,
                'template_target_sumatif' => $templateSumatifTarget,
                'target_sumatif' => $targetSumatif,
                'published_sumatif_count' => $publishedSumatifCount,
                'is_device_complete' => $isDeviceComplete,
            ];
        }

        // Tugas mandatory yang dipublikasikan di kelas ini (untuk progres aktivitas siswa)
        $publishedMandatoryTasks = $publishedAssignments->filter(function ($a) {
            return $a->fungsi_asesmen === 'SUMATIF' || (bool) $a->wajib_urut;
        })->values();

        $studentsMatrix = [];

        foreach ($students as $student) {
            $sid = (int) $student->id_siswa;
            $tpRows = [];
            $tpRawMeansForSubject = [];
            $allTpsFinal = $tps->isNotEmpty();

            $achievedTps = [];
            $needsStrengtheningTps = [];

            foreach ($tps as $tp) {
                $meta = $tpMeta[$tp->id_tp];
                $batasKktp = $meta['batas_kktp'];
                $sumatifScores = [];
                $evidenceItems = [];
                $hasRemedialInTp = false;

                // 1. Bukti sumatif langsung pada TP
                foreach ($meta['direct_sumatif'] as $task) {
                    $sub = $task->submissions->firstWhere('id_siswa', $sid);
                    $eff = $this->effectiveSubmissionScore($sub, $batasKktp, $remedialPolicy);
                    if ($sub && $sub->is_remedial) {
                        $hasRemedialInTp = true;
                    }
                    if ($eff !== null) {
                        $sumatifScores[] = $eff;
                    }
                    $evidenceItems[] = [
                        'id_tugas' => $task->id_tugas,
                        'urutan_tp' => $task->urutan_tp,
                        'judul' => $task->judul,
                        'jenis_kegiatan' => $task->jenis_kegiatan,
                        'fungsi_asesmen' => 'SUMATIF',
                        'submitted' => $sub && $sub->first_submitted_at !== null,
                        'status_submission' => $sub?->status,
                        'nilai' => $eff !== null ? round($eff, 1) : null,
                        'nilai_awal' => $sub?->nilai_awal,
                        'nilai_remedial' => $sub?->nilai_remedial,
                        'is_remedial' => (bool) ($sub?->is_remedial ?? false),
                        'feedback' => $sub?->feedback,
                    ];
                }

                // 2. Bukti sumatif lintas TP (Ulangan Harian gabungan beberapa TP -> pakai skor per TP!)
                foreach ($meta['cross_sumatif'] as $crossTask) {
                    $sub = $crossTask->submissions->firstWhere('id_siswa', $sid);
                    $tpScoreRec = $sub?->tpScores?->firstWhere('id_tp', $tp->id_tp);
                    $crossVal = ($sub && $sub->status === 'DINILAI' && $tpScoreRec && $tpScoreRec->nilai !== null)
                        ? (float) $tpScoreRec->nilai
                        : null;

                    if ($crossVal !== null) {
                        $sumatifScores[] = $crossVal;
                    }
                    $evidenceItems[] = [
                        'id_tugas' => $crossTask->id_tugas,
                        'urutan_tp' => null,
                        'judul' => $crossTask->judul . ' (Lintas TP)',
                        'jenis_kegiatan' => $crossTask->jenis_kegiatan,
                        'fungsi_asesmen' => 'SUMATIF',
                        'submitted' => $sub && $sub->first_submitted_at !== null,
                        'status_submission' => $sub?->status,
                        'nilai' => $crossVal !== null ? round($crossVal, 1) : null,
                        'feedback' => $tpScoreRec?->catatan ?? $sub?->feedback,
                    ];
                }

                // 3. Fallback legacy assessment_tp bila belum ada slot tugas
                foreach ($meta['legacy_sumatif'] as $legAsm) {
                    $sc = $legAsm->scores->firstWhere('id_siswa', $sid);
                    $val = ($sc && $sc->nilai !== null) ? (float) $sc->nilai : null;
                    if ($val !== null) {
                        $sumatifScores[] = $val;
                    }
                }

                // 4. Aktivitas Formatif pada TP (dipantau terpisah, 0% nilai akademik)
                $formatifSubmitted = 0;
                foreach ($meta['formatif'] as $fTask) {
                    $fSub = $fTask->submissions->firstWhere('id_siswa', $sid);
                    if ($fSub && $fSub->first_submitted_at !== null) {
                        $formatifSubmitted++;
                    }
                    $evidenceItems[] = [
                        'id_tugas' => $fTask->id_tugas,
                        'urutan_tp' => $fTask->urutan_tp,
                        'judul' => $fTask->judul,
                        'jenis_kegiatan' => $fTask->jenis_kegiatan,
                        'fungsi_asesmen' => 'FORMATIF',
                        'submitted' => $fSub && $fSub->first_submitted_at !== null,
                        'status_submission' => $fSub?->status,
                        'nilai' => ($fSub && $fSub->status === 'DINILAI' && $fSub->nilai !== null) ? (int) $fSub->nilai : null,
                        'feedback' => $fSub?->feedback,
                    ];
                }

                $gradedCount = count($sumatifScores);
                $publishedCount = $meta['published_sumatif_count'];
                $rawMean = $gradedCount > 0 ? (array_sum($sumatifScores) / $gradedCount) : null;
                $isTpFinal = $meta['is_device_complete'] && $gradedCount === $publishedCount;

                if (!$isTpFinal) {
                    $allTpsFinal = false;
                }

                if ($rawMean !== null) {
                    $tpRawMeansForSubject[] = $rawMean;
                    if ($rawMean >= $batasKktp) {
                        $achievedTps[] = ['tp' => $tp, 'mean' => $rawMean];
                    } else {
                        $needsStrengtheningTps[] = ['tp' => $tp, 'mean' => $rawMean];
                    }
                }

                $kompetensiStatus = $rawMean === null
                    ? 'BELUM_CUKUP_BUKTI'
                    : ($rawMean >= $batasKktp ? 'TERCAPAI' : 'PERLU_PENGUATAN');

                $labelKelengkapan = $publishedCount === 0
                    ? 'Belum ada penilaian'
                    : ($gradedCount === 0 ? 'Belum dinilai' : ($isTpFinal ? 'Final' : 'Sementara'));

                $tpRows[] = [
                    'id_tp' => $tp->id_tp,
                    'id_cp' => $tp->id_cp,
                    'kode_tp' => $tp->kode_tp,
                    'deskripsi_tp' => $tp->deskripsi_tp,
                    'kriteria_ketercapaian' => $tp->kriteria_ketercapaian,
                    'batas_kktp' => $batasKktp,
                    'nilai_raw' => $rawMean,
                    'nilai' => $rawMean !== null ? round($rawMean, 1) : null,
                    'graded_sumatif_count' => $gradedCount,
                    'published_sumatif_count' => $publishedCount,
                    'target_sumatif_count' => $meta['target_sumatif'],
                    'is_device_complete' => $meta['is_device_complete'],
                    'is_final' => $isTpFinal,
                    'label_kelengkapan' => $labelKelengkapan,
                    'kompetensi_status' => $kompetensiStatus,
                    'has_remedial' => $hasRemedialInTp,
                    'formatif_total' => $meta['formatif']->count(),
                    'formatif_submitted' => $formatifSubmitted,
                    'evidences' => $evidenceItems,
                ];
            }

            // Rekap per CP khusus monitoring (TIDAK dipakai sebagai bobot perantara Nilai Mapel!)
            $cpSummaries = [];
            foreach ($cps as $cp) {
                $cpTpRows = array_filter($tpRows, fn ($r) => (int) $r['id_cp'] === (int) $cp->id_cp && $r['nilai_raw'] !== null);
                $cpMean = count($cpTpRows) > 0
                    ? round(array_sum(array_column($cpTpRows, 'nilai_raw')) / count($cpTpRows), 1)
                    : null;
                $cpSummaries[] = [
                    'id_cp' => $cp->id_cp,
                    'kode_cp' => $cp->kode_cp,
                    'judul_cp' => $cp->judul_cp,
                    'rata_cp' => $cpMean,
                ];
            }

            // Rata-rata Mapel Periode = rata-rata langsung seluruh TP yang sudah bernilai
            $subjectRawMean = count($tpRawMeansForSubject) > 0
                ? (array_sum($tpRawMeansForSubject) / count($tpRawMeansForSubject))
                : null;

            // Aktivitas pengumpulan tugas wajib siswa ini
            $mandatorySubmitted = 0;
            $mandatoryLate = 0;
            $mandatoryNeedsRevision = 0;
            foreach ($publishedMandatoryTasks as $mTask) {
                $mSub = $mTask->submissions->firstWhere('id_siswa', $sid);
                if ($mSub && $mSub->first_submitted_at !== null) {
                    $mandatorySubmitted++;
                    if ($mSub->is_late) {
                        $mandatoryLate++;
                    }
                }
                if ($mSub && $mSub->status === 'DITOLAK') {
                    $mandatoryNeedsRevision++;
                }
            }

            // Draft deskripsi capaian kompetensi berbahasa positif (ditinjau guru)
            $deskripsiDraft = $this->composePositiveCompetencyDraft($achievedTps, $needsStrengtheningTps);

            $studentsMatrix[$sid] = [
                'id_siswa' => $sid,
                'nis' => $student->nis,
                'nama_siswa' => $student->nama_siswa,
                'rata_tp_raw' => $subjectRawMean,
                'rata_tp' => $subjectRawMean !== null ? round($subjectRawMean, 1) : null,
                'graded_tp_count' => count($tpRawMeansForSubject),
                'total_tp_count' => $tps->count(),
                'is_mapel_final' => $allTpsFinal && count($tpRawMeansForSubject) === $tps->count() && $tps->count() > 0,
                'label_status_mapel' => $tps->isEmpty()
                    ? 'Belum ada TP'
                    : (count($tpRawMeansForSubject) === 0
                        ? 'Belum dinilai'
                        : (($allTpsFinal && count($tpRawMeansForSubject) === $tps->count()) ? 'Final' : 'Sementara')),
                'mandatory_total' => $publishedMandatoryTasks->count(),
                'mandatory_submitted' => $mandatorySubmitted,
                'mandatory_late' => $mandatoryLate,
                'mandatory_needs_revision' => $mandatoryNeedsRevision,
                'tps' => $tpRows,
                'cps' => $cpSummaries,
                'deskripsi_capaian_draft' => $deskripsiDraft,
            ];
        }

        return [
            'academic_year' => $academicYear,
            'semester' => $semester,
            'kkm' => $defaultKkm,
            'remedial_policy' => $remedialPolicy,
            'cps' => $cps,
            'tps' => $tps->map(fn ($tp) => [
                'id_tp' => $tp->id_tp,
                'id_cp' => $tp->id_cp,
                'kode_tp' => $tp->kode_tp,
                'deskripsi_tp' => $tp->deskripsi_tp,
                'kriteria_ketercapaian' => $tp->kriteria_ketercapaian,
                'batas_kktp' => $tpMeta[$tp->id_tp]['batas_kktp'],
                'template_target_sumatif' => $tpMeta[$tp->id_tp]['template_target_sumatif'],
                'target_sumatif' => $tpMeta[$tp->id_tp]['target_sumatif'],
                'published_sumatif_count' => $tpMeta[$tp->id_tp]['published_sumatif_count'],
                'is_device_complete' => $tpMeta[$tp->id_tp]['is_device_complete'],
            ])->values(),
            'published_assignments_count' => $publishedAssignments->count(),
            'published_mandatory_count' => $publishedMandatoryTasks->count(),
            'students' => $studentsMatrix,
        ];
    }

    protected function composePositiveCompetencyDraft(array $achievedTps, array $needsStrengtheningTps): string
    {
        if (empty($achievedTps) && empty($needsStrengtheningTps)) {
            return 'Belum cukup bukti penilaian sumatif untuk menyusun deskripsi capaian kompetensi.';
        }

        $parts = [];
        if (!empty($achievedTps)) {
            usort($achievedTps, fn ($a, $b) => $b['mean'] <=> $a['mean']);
            $best = $achievedTps[0]['tp'];
            $parts[] = 'Menunjukkan penguasaan yang baik dalam ' . lcfirst(rtrim($best->deskripsi_tp, '.')) . '.';
        }
        if (!empty($needsStrengtheningTps)) {
            usort($needsStrengtheningTps, fn ($a, $b) => $a['mean'] <=> $b['mean']);
            $weak = $needsStrengtheningTps[0]['tp'];
            $parts[] = 'Perlu penguatan dan pendampingan lebih lanjut pada kompetensi ' . lcfirst(rtrim($weak->deskripsi_tp, '.')) . '.';
        }

        return implode(' ', $parts);
    }

    /**
     * Menghitung nilai rapor tengah semester untuk kelas dan mapel tertentu.
     * Mendukung:
     * - MURNI_TP (Default Kurikulum Merdeka: 100% Rata-rata Sumatif TP; Formatif & Absensi dipisah 0% akademik)
     * - KOMBINASI_TP_SAS (Kombinasi Rata-rata Sumatif TP + STS)
     * - LEGACY_BOBOT (Kompatibilitas data historis)
     */
    /**
     * Hitung Formasi Nilai Resmi Sekolah:
     * - Mid Semester (Rapor Bayangan): 10% Absensi Sesi (hanya HADIR=100%) + 60% NH + 30% PTS
     * - Akhir Semester (PAS/SAS): 60% NH + 15% PTS + 25% PAS
     */
    public function calculateOfficialMidAndFinal(int $idKelas, int $idMapel): array
    {
        $tpMatrix = $this->calculateClassTpMatrix($idKelas, $idMapel);
        $students = Student::where('id_kelas', $idKelas)->orderBy('nama_siswa')->get();

        $sessionIds = KbmSession::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->whereIn('status_sesi', ['AKTIF', 'SELESAI'])
            ->pluck('id');

        $stsAssessment = Assessment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('kategori', 'SUMATIF')
            ->whereIn('bentuk_asesmen', ['STS', 'Sumatif Tengah Semester'])
            ->first();

        $sasAssessment = Assessment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('kategori', 'SUMATIF')
            ->whereIn('bentuk_asesmen', ['SAS', 'Sumatif Akhir Semester'])
            ->first();

        $stsScores = $stsAssessment
            ? StudentAssessmentScore::where('id_assessment', $stsAssessment->id_assessment)->pluck('nilai', 'id_siswa')
            : collect();
        $sasScores = $sasAssessment
            ? StudentAssessmentScore::where('id_assessment', $sasAssessment->id_assessment)->pluck('nilai', 'id_siswa')
            : collect();

        $rows = [];
        foreach ($students as $s) {
            $sid = (int) $s->id_siswa;
            if ($sessionIds->isNotEmpty()) {
                $totalSesi = \App\Models\StudentAttendance::whereIn('id_kbm_session', $sessionIds)
                    ->where('id_siswa', $sid)
                    ->count();
                $hadirSesi = \App\Models\StudentAttendance::whereIn('id_kbm_session', $sessionIds)
                    ->where('id_siswa', $sid)
                    ->where('status', 'HADIR')
                    ->count();
                $absensi = $totalSesi > 0 ? round(($hadirSesi / $totalSesi) * 100, 2) : 100.0;
            } else {
                $absensi = 100.0;
            }

            $nh = (float) ($tpMatrix['students'][$sid]['rata_tp'] ?? 0);
            $pts = $stsScores->has($sid) && $stsScores->get($sid) !== null ? (float) $stsScores->get($sid) : 0.0;
            $pas = $sasScores->has($sid) && $sasScores->get($sid) !== null ? (float) $sasScores->get($sid) : 0.0;

            $nrBayangan = round((0.10 * $absensi) + (0.60 * $nh) + (0.30 * $pts), 2);
            $nrAkhir = round((0.60 * $nh) + (0.15 * $pts) + (0.25 * $pas), 2);

            $rows[] = [
                'id_siswa' => $sid,
                'nis' => $s->nis,
                'nisn' => $s->nisn ?? '',
                'nama_siswa' => $s->nama_siswa,
                'absensi' => $absensi,
                'nh' => round($nh, 2),
                'pts' => $pts,
                'pas' => $pas,
                'nr_bayangan' => (int) round($nrBayangan),
                'nr_akhir' => (int) round($nrAkhir),
            ];
        }

        return $rows;
    }

    public function calculateMidSemesterGrades($idKelas, $idMapel)
    {
        $config = SchoolGradingConfig::where('tipe_rapor', 'TENGAH_SEMESTER')
            ->where('is_active', true)
            ->first() ?? new SchoolGradingConfig([
                'skema_penilaian' => 'MURNI_TP',
                'bobot_sumatif_tp' => 100,
                'bobot_absensi' => 0,
                'bobot_formatif' => 0,
                'bobot_sts' => 0,
                'bobot_sas' => 0,
                'bobot_tugas' => 0,
                'kebijakan_remedial' => 'BATAS_KKTP',
                'policy_version' => '2026.1-KM',
            ]);

        $skema = $config->skema_penilaian ?: 'MURNI_TP';
        $tpMatrix = $this->calculateClassTpMatrix((int) $idKelas, (int) $idMapel, null, null, $config->kebijakan_remedial ?? 'BATAS_KKTP');
        $students = Student::where('id_kelas', $idKelas)->orderBy('nama_siswa')->get();

        $totalSessions = KbmSession::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('status_sesi', 'SELESAI')
            ->count();

        $stsAssessment = Assessment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('kategori', 'SUMATIF')
            ->where(function ($q) {
                $q->where('bentuk_asesmen', 'STS')
                    ->orWhere('bentuk_asesmen', 'Sumatif Tengah Semester');
            })
            ->where('status', 'SELESAI')
            ->first();

        $formativeAssessments = Assessment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('kategori', 'FORMATIF')
            ->where('status', 'SELESAI')
            ->get();

        $formatifTasks = Assignment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('fungsi_asesmen', 'FORMATIF')
            ->whereIn('status', ['AKTIF', 'SELESAI', 'DITUTUP'])
            ->get();

        $result = [];

        foreach ($students as $student) {
            $sid = (int) $student->id_siswa;
            $tpStudent = $tpMatrix['students'][$sid] ?? null;

            // 1. Informasi Kehadiran Operasional (terpisah dari nilai akademik pada mode Kurikulum Merdeka)
            $presentSessions = StudentAttendance::where('id_siswa', $sid)
                ->where('status', 'HADIR')
                ->whereHas('kbmSession', function ($q) use ($idKelas, $idMapel) {
                    $q->where('id_kelas', $idKelas)
                        ->where('id_mapel', $idMapel)
                        ->where('status_sesi', 'SELESAI');
                })
                ->count();
            $nilaiAbsensi = $totalSessions > 0 ? round(($presentSessions / $totalSessions) * 100, 1) : 100.0;

            // 2. Informasi Latihan Formatif (terpisah dari nilai akademik pada mode Kurikulum Merdeka)
            $fScores = StudentAssessmentScore::whereIn('id_assessment', $formativeAssessments->pluck('id_assessment'))
                ->where('id_siswa', $sid)
                ->whereNotNull('nilai')
                ->pluck('nilai')
                ->map(fn ($v) => (float) $v)
                ->all();
            $fTaskScores = AssignmentSubmission::whereIn('id_tugas', $formatifTasks->pluck('id_tugas'))
                ->where('id_siswa', $sid)
                ->where('status', 'DINILAI')
                ->whereNotNull('nilai')
                ->pluck('nilai')
                ->map(fn ($v) => (float) $v)
                ->all();
            $allFormative = array_merge($fScores, $fTaskScores);
            $nilaiFormatif = count($allFormative) > 0 ? round(array_sum($allFormative) / count($allFormative), 1) : null;

            // 3. STS
            $nilaiSts = null;
            if ($stsAssessment) {
                $scoreRecord = StudentAssessmentScore::where('id_assessment', $stsAssessment->id_assessment)
                    ->where('id_siswa', $sid)
                    ->first();
                $nilaiSts = ($scoreRecord && $scoreRecord->nilai !== null) ? (float) $scoreRecord->nilai : null;
            }

            // 4. Rata-rata Sumatif TP
            $rataTpRaw = $tpStudent['rata_tp_raw'] ?? null;
            $rataTpDisplay = $tpStudent['rata_tp'] ?? null;

            // 5. Kalkulasi Nilai Rapor sesuai skema kebijakan aktif (tanpa hitung ganda)
            $nilaiRapor = null;
            if ($skema === 'MURNI_TP') {
                $nilaiRapor = $rataTpRaw !== null ? (int) round($rataTpRaw) : null;
            } elseif ($skema === 'KOMBINASI_TP_SAS') {
                $bTp = (int) ($config->bobot_sumatif_tp ?? 70);
                $bSts = (int) ($config->bobot_sts ?? 30);
                $wSum = 0.0;
                $wTotal = 0;
                if ($rataTpRaw !== null && $bTp > 0) {
                    $wSum += $rataTpRaw * $bTp;
                    $wTotal += $bTp;
                }
                if ($nilaiSts !== null && $bSts > 0) {
                    $wSum += $nilaiSts * $bSts;
                    $wTotal += $bSts;
                }
                $nilaiRapor = $wTotal > 0 ? (int) round($wSum / $wTotal) : null;
            } else {
                // LEGACY_BOBOT untuk kompatibilitas periode lama
                $wSum = 0.0;
                $wTotal = 0;
                if ($nilaiFormatif !== null && $config->bobot_formatif > 0) {
                    $wSum += $nilaiFormatif * $config->bobot_formatif;
                    $wTotal += $config->bobot_formatif;
                }
                if ($nilaiSts !== null && $config->bobot_sts > 0) {
                    $wSum += $nilaiSts * $config->bobot_sts;
                    $wTotal += $config->bobot_sts;
                }
                if ($rataTpRaw !== null && $config->bobot_tugas > 0) {
                    $wSum += $rataTpRaw * $config->bobot_tugas;
                    $wTotal += $config->bobot_tugas;
                }
                if ($config->bobot_absensi > 0) {
                    $wSum += $nilaiAbsensi * $config->bobot_absensi;
                    $wTotal += $config->bobot_absensi;
                }
                $nilaiRapor = $wTotal > 0 ? (int) round($wSum / $wTotal) : null;
            }

            $result[] = [
                'id_siswa' => $sid,
                'nama' => $student->nama_siswa,
                'nis' => $student->nis,
                'absensi' => $nilaiAbsensi,
                'formatif' => $nilaiFormatif,
                'rata_tp' => $rataTpDisplay,
                'sts' => $nilaiSts,
                'tugas' => $rataTpDisplay,
                'nilai_rapor' => $nilaiRapor,
                'is_final' => (bool) ($tpStudent['is_mapel_final'] ?? false),
                'label_kelengkapan' => $tpStudent['label_status_mapel'] ?? 'Belum dinilai',
            ];
        }

        return [
            'students' => $result,
            'config' => $config,
            'tp_matrix' => $tpMatrix,
        ];
    }

    /**
     * Menghitung nilai rapor akhir semester untuk kelas dan mapel tertentu.
     */
    public function calculateEndSemesterGrades($idKelas, $idMapel)
    {
        $config = SchoolGradingConfig::where('tipe_rapor', 'AKHIR_SEMESTER')
            ->where('is_active', true)
            ->first() ?? new SchoolGradingConfig([
                'skema_penilaian' => 'MURNI_TP',
                'bobot_sumatif_tp' => 100,
                'bobot_absensi' => 0,
                'bobot_formatif' => 0,
                'bobot_sts' => 0,
                'bobot_sas' => 0,
                'bobot_tugas' => 0,
                'kebijakan_remedial' => 'BATAS_KKTP',
                'policy_version' => '2026.1-KM',
            ]);

        $skema = $config->skema_penilaian ?: 'MURNI_TP';
        $tpMatrix = $this->calculateClassTpMatrix((int) $idKelas, (int) $idMapel, null, null, $config->kebijakan_remedial ?? 'BATAS_KKTP');
        $students = Student::where('id_kelas', $idKelas)->orderBy('nama_siswa')->get();

        $stsAssessment = Assessment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('kategori', 'SUMATIF')
            ->where(function ($q) {
                $q->where('bentuk_asesmen', 'STS')
                    ->orWhere('bentuk_asesmen', 'Sumatif Tengah Semester');
            })
            ->where('status', 'SELESAI')
            ->first();

        $sasAssessment = Assessment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('kategori', 'SUMATIF')
            ->where(function ($q) {
                $q->where('bentuk_asesmen', 'SAS')
                    ->orWhere('bentuk_asesmen', 'Sumatif Akhir Semester');
            })
            ->where('status', 'SELESAI')
            ->first();

        $formativeAssessments = Assessment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('kategori', 'FORMATIF')
            ->where('status', 'SELESAI')
            ->get();

        $formatifTasks = Assignment::where('id_kelas', $idKelas)
            ->where('id_mapel', $idMapel)
            ->where('fungsi_asesmen', 'FORMATIF')
            ->whereIn('status', ['AKTIF', 'SELESAI', 'DITUTUP'])
            ->get();

        $result = [];

        foreach ($students as $student) {
            $sid = (int) $student->id_siswa;
            $tpStudent = $tpMatrix['students'][$sid] ?? null;

            $fScores = StudentAssessmentScore::whereIn('id_assessment', $formativeAssessments->pluck('id_assessment'))
                ->where('id_siswa', $sid)
                ->whereNotNull('nilai')
                ->pluck('nilai')
                ->map(fn ($v) => (float) $v)
                ->all();
            $fTaskScores = AssignmentSubmission::whereIn('id_tugas', $formatifTasks->pluck('id_tugas'))
                ->where('id_siswa', $sid)
                ->where('status', 'DINILAI')
                ->whereNotNull('nilai')
                ->pluck('nilai')
                ->map(fn ($v) => (float) $v)
                ->all();
            $allFormative = array_merge($fScores, $fTaskScores);
            $nilaiFormatif = count($allFormative) > 0 ? round(array_sum($allFormative) / count($allFormative), 1) : null;

            $nilaiSts = null;
            if ($stsAssessment) {
                $scoreRecord = StudentAssessmentScore::where('id_assessment', $stsAssessment->id_assessment)
                    ->where('id_siswa', $sid)
                    ->first();
                $nilaiSts = ($scoreRecord && $scoreRecord->nilai !== null) ? (float) $scoreRecord->nilai : null;
            }

            $nilaiSas = null;
            if ($sasAssessment) {
                $scoreRecord = StudentAssessmentScore::where('id_assessment', $sasAssessment->id_assessment)
                    ->where('id_siswa', $sid)
                    ->first();
                $nilaiSas = ($scoreRecord && $scoreRecord->nilai !== null) ? (float) $scoreRecord->nilai : null;
            }

            $rataTpRaw = $tpStudent['rata_tp_raw'] ?? null;
            $rataTpDisplay = $tpStudent['rata_tp'] ?? null;

            $nilaiRapor = null;
            if ($skema === 'MURNI_TP') {
                $nilaiRapor = $rataTpRaw !== null ? (int) round($rataTpRaw) : null;
            } elseif ($skema === 'KOMBINASI_TP_SAS') {
                $bTp = (int) ($config->bobot_sumatif_tp ?? 70);
                $bSts = (int) ($config->bobot_sts ?? 0);
                $bSas = (int) ($config->bobot_sas ?? 30);
                $wSum = 0.0;
                $wTotal = 0;
                if ($rataTpRaw !== null && $bTp > 0) {
                    $wSum += $rataTpRaw * $bTp;
                    $wTotal += $bTp;
                }
                if ($nilaiSts !== null && $bSts > 0) {
                    $wSum += $nilaiSts * $bSts;
                    $wTotal += $bSts;
                }
                if ($nilaiSas !== null && $bSas > 0) {
                    $wSum += $nilaiSas * $bSas;
                    $wTotal += $bSas;
                }
                $nilaiRapor = $wTotal > 0 ? (int) round($wSum / $wTotal) : null;
            } else {
                // LEGACY_BOBOT
                $wSum = 0.0;
                $wTotal = 0;
                if ($nilaiFormatif !== null && $config->bobot_formatif > 0) {
                    $wSum += $nilaiFormatif * $config->bobot_formatif;
                    $wTotal += $config->bobot_formatif;
                }
                if ($nilaiSts !== null && $config->bobot_sts > 0) {
                    $wSum += $nilaiSts * $config->bobot_sts;
                    $wTotal += $config->bobot_sts;
                }
                if ($nilaiSas !== null && $config->bobot_sas > 0) {
                    $wSum += $nilaiSas * $config->bobot_sas;
                    $wTotal += $config->bobot_sas;
                }
                if ($rataTpRaw !== null && $config->bobot_tugas > 0) {
                    $wSum += $rataTpRaw * $config->bobot_tugas;
                    $wTotal += $config->bobot_tugas;
                }
                $nilaiRapor = $wTotal > 0 ? (int) round($wSum / $wTotal) : null;
            }

            $result[] = [
                'id_siswa' => $sid,
                'nama' => $student->nama_siswa,
                'nis' => $student->nis,
                'formatif' => $nilaiFormatif,
                'rata_tp' => $rataTpDisplay,
                'sts' => $nilaiSts,
                'sas' => $nilaiSas,
                'tugas' => $rataTpDisplay,
                'nilai_rapor' => $nilaiRapor,
                'is_final' => (bool) ($tpStudent['is_mapel_final'] ?? false),
                'label_kelengkapan' => $tpStudent['label_status_mapel'] ?? 'Belum dinilai',
                'deskripsi_capaian_draft' => $tpStudent['deskripsi_capaian_draft'] ?? '',
            ];
        }

        return [
            'students' => $result,
            'config' => $config,
            'tp_matrix' => $tpMatrix,
        ];
    }

    /**
     * Menghitung progress ketercapaian Tujuan Pembelajaran (TP) untuk satu siswa pada mapel tertentu.
     */
    public function calculateStudentTpProgress($idSiswa, $idMapel)
    {
        $student = Student::withoutGlobalScope('active')->findOrFail($idSiswa);
        $matrix = $this->calculateClassTpMatrix((int) $student->id_kelas, (int) $idMapel);
        $studentData = $matrix['students'][(int) $idSiswa] ?? null;

        if (!$studentData || empty($studentData['tps'])) {
            return [
                'progress_percent' => 0,
                'kkm' => $matrix['kkm'],
                'total_tps' => 0,
                'achieved_tps' => 0,
                'tps' => [],
            ];
        }

        $totalTps = count($studentData['tps']);
        $achievedCount = 0;
        $tpResults = [];

        foreach ($studentData['tps'] as $row) {
            $isTercapai = $row['kompetensi_status'] === 'TERCAPAI';
            if ($isTercapai) {
                $achievedCount++;
            }

            $tpResults[] = [
                'id_tp' => $row['id_tp'],
                'kode_tp' => $row['kode_tp'],
                'deskripsi_tp' => $row['deskripsi_tp'],
                'kriteria_ketercapaian' => $row['kriteria_ketercapaian'],
                'batas_kktp' => $row['batas_kktp'],
                'semester' => $matrix['semester'],
                'status' => $row['nilai'] === null
                    ? 'BELUM_DIMULAI'
                    : ($isTercapai ? 'TERCAPAI' : 'BELUM_TERCAPAI'),
                'kompetensi_status' => $row['kompetensi_status'],
                'rata_nilai' => $row['nilai'],
                'nilai' => $row['nilai'],
                'label_kelengkapan' => $row['label_kelengkapan'],
                'graded_sumatif_count' => $row['graded_sumatif_count'],
                'target_sumatif_count' => $row['target_sumatif_count'],
            ];
        }

        return [
            'progress_percent' => $totalTps > 0 ? (int) round(($achievedCount / $totalTps) * 100) : 0,
            'kkm' => $matrix['kkm'],
            'total_tps' => $totalTps,
            'achieved_tps' => $achievedCount,
            'deskripsi_draft' => $studentData['deskripsi_capaian_draft'],
            'tps' => $tpResults,
        ];
    }

    /**
     * Mesin agregasi tunggal Monitoring Pembelajaran & Nilai (3 Panel Terpisah: Aktivitas, Penilaian, Kompetensi)
     * untuk Wali Kelas (scope kelas perwalian) dan Admin Kurikulum (scope otorisasi server-side).
     */
    public function buildMonitoringDashboard(array $filters, User $viewer, string $scopeMode = 'ADMIN'): array
    {
        $setting = AppSetting::current();
        $academicYear = $filters['academic_year'] ?? ($setting->academic_year ?? '2026/2027');
        $semester = $filters['semester'] ?? ($setting->active_semester ?? 'GANJIL');

        // 1. Otorisasi Server-Side Ketat
        if ($scopeMode === 'WALIKELAS') {
            $homeroom = Clas::where('id_guru_wali', $viewer->id_guru)->where('is_active', true)->first();
            if (!$homeroom) {
                abort(403, 'Anda bukan wali kelas aktif.');
            }
            $allowedClasses = collect([$homeroom]);
        } else {
            if (!$viewer->canMonitorCurriculum()) {
                abort(403, 'Akun Anda tidak memiliki kewenangan monitoring kurikulum.');
            }
            $scopedIds = $viewer->allowedMonitoringClassIds();
            $clsQuery = Clas::where('is_active', true)->orderBy('nama_kelas');
            if (is_array($scopedIds)) {
                $clsQuery->whereIn('id_kelas', $scopedIds);
            }
            $allowedClasses = $clsQuery->get();
        }

        $allowedClassIds = $allowedClasses->pluck('id_kelas')->map(fn ($v) => (int) $v)->all();

        // Validasi filter id_kelas terhadap cakupan izin!
        $filterKelasId = !empty($filters['id_kelas']) ? (int) $filters['id_kelas'] : null;
        if ($filterKelasId !== null && !in_array($filterKelasId, $allowedClassIds, true)) {
            abort(403, 'Kelas di luar cakupan kewenangan monitoring Anda.');
        }

        $targetClassIds = $filterKelasId !== null ? [$filterKelasId] : $allowedClassIds;

        // Ambil alokasi kelas-mapel sesuai filter
        $csQuery = ClassSubject::with(['clas', 'subject', 'guruMutlak'])
            ->whereIn('id_kelas', $targetClassIds);

        if (!empty($filters['id_mapel'])) {
            $csQuery->where('id_mapel', (int) $filters['id_mapel']);
        }
        if (!empty($filters['id_guru'])) {
            $csQuery->where('id_guru_mutlak', (int) $filters['id_guru']);
        }

        $groupedAllocations = $csQuery->get()
            ->filter(fn ($cs) => $cs->clas && $cs->subject)
            ->groupBy(fn ($cs) => $cs->id_kelas . '-' . $cs->id_mapel);

        // Akumulator 3 Panel Terpisah (menggunakan denominator pasangan siswa-tugas wajib / siswa-TP agar tidak bias!)
        $panelAktivitas = [
            'pasangan_wajib_total' => 0,
            'sudah_dikumpulkan' => 0,
            'belum_dikumpulkan' => 0,
            'terlambat' => 0,
            'perlu_perbaikan' => 0,
            'persentase_kumpul' => null, // null bila belum ada tugas dipublikasikan
        ];

        $panelPenilaian = [
            'jumlah_cp' => 0,
            'jumlah_tp' => 0,
            'target_slot_sumatif' => 0,
            'slot_sumatif_dipublikasikan' => 0,
            'perangkat_belum_lengkap' => 0,
            'pasangan_sumatif_total' => 0,
            'pasangan_sumatif_dinilai' => 0,
            'menunggu_penilaian' => 0,
            'persentase_dinilai' => null,
        ];

        $panelKompetensi = [
            'pasangan_siswa_tp_total' => 0,
            'tercapai' => 0,
            'perlu_penguatan' => 0,
            'belum_cukup_bukti' => 0,
            'sudah_remedial' => 0,
        ];

        $rows = [];
        $drilldown = null;

        $selectedAllocId = !empty($filters['drill_kelas']) && !empty($filters['drill_mapel'])
            ? ((int) $filters['drill_kelas'] . '-' . (int) $filters['drill_mapel'])
            : ($groupedAllocations->count() === 1 ? $groupedAllocations->keys()->first() : null);

        foreach ($groupedAllocations as $rowKey => $allocGroup) {
            $cs = $allocGroup->first();
            $teacherNamesJoined = $allocGroup->map(fn ($a) => $a->guruMutlak?->nama_guru)
                ->filter()
                ->unique()
                ->implode(', ') ?: '-';

            $matrix = $this->calculateClassTpMatrix((int) $cs->id_kelas, (int) $cs->id_mapel, $academicYear, $semester);
            $studentCount = count($matrix['students']);
            $publishedMandatory = (int) $matrix['published_mandatory_count'];

            // 1. Panel Aktivitas untuk alokasi ini
            $allocMandatoryPairs = $studentCount * $publishedMandatory;
            $allocSubmittedPairs = 0;
            $allocLatePairs = 0;
            $allocRevisionPairs = 0;

            // 2. Panel Penilaian untuk alokasi ini
            $allocTargetSlots = 0;
            $allocPublishedSumatifSlots = 0;
            $allocIncompleteTps = 0;
            foreach ($matrix['tps'] as $tpInfo) {
                $allocTargetSlots += (int) $tpInfo['template_target_sumatif'];
                $allocPublishedSumatifSlots += (int) $tpInfo['published_sumatif_count'];
                if (!$tpInfo['is_device_complete']) {
                    $allocIncompleteTps++;
                }
            }

            $allocSumatifPairsTotal = $studentCount * $allocPublishedSumatifSlots;
            $allocSumatifPairsGraded = 0;
            $allocWaitingGrading = 0;

            // 3. Panel Kompetensi untuk alokasi ini
            $allocStudentTpPairs = $studentCount * count($matrix['tps']);
            $allocTercapai = 0;
            $allocPenguatan = 0;
            $allocBelumBukti = 0;
            $allocRemedial = 0;

            $allocSubjectMeans = [];
            $allStudentsFinal = $studentCount > 0 && count($matrix['tps']) > 0;

            foreach ($matrix['students'] as $st) {
                $allocSubmittedPairs += $st['mandatory_submitted'];
                $allocLatePairs += $st['mandatory_late'];
                $allocRevisionPairs += $st['mandatory_needs_revision'];

                if ($st['rata_tp_raw'] !== null) {
                    $allocSubjectMeans[] = $st['rata_tp_raw'];
                }
                if (!$st['is_mapel_final']) {
                    $allStudentsFinal = false;
                }

                foreach ($st['tps'] as $tpRow) {
                    $allocSumatifPairsGraded += $tpRow['graded_sumatif_count'];
                    foreach ($tpRow['evidences'] as $ev) {
                        if ($ev['fungsi_asesmen'] === 'SUMATIF' && $ev['submitted'] && $ev['nilai'] === null && $ev['status_submission'] !== 'DITOLAK') {
                            $allocWaitingGrading++;
                        }
                    }

                    if ($tpRow['kompetensi_status'] === 'TERCAPAI') {
                        $allocTercapai++;
                    } elseif ($tpRow['kompetensi_status'] === 'PERLU_PENGUATAN') {
                        $allocPenguatan++;
                    } else {
                        $allocBelumBukti++;
                    }

                    if ($tpRow['has_remedial']) {
                        $allocRemedial++;
                    }
                }
            }

            // Filter status kelengkapan bila diminta
            $isCompleteRow = $allocIncompleteTps === 0 && $allocPublishedSumatifSlots > 0 && $allocWaitingGrading === 0;
            if (!empty($filters['status_kelengkapan'])) {
                if ($filters['status_kelengkapan'] === 'BELUM_ISI_PERANGKAT' && $matrix['cps']->count() > 0) {
                    continue;
                }
                if ($filters['status_kelengkapan'] === 'BELUM_LENGKAP' && $isCompleteRow) {
                    continue;
                }
                if ($filters['status_kelengkapan'] === 'MENUNGGU_NILAI' && $allocWaitingGrading === 0) {
                    continue;
                }
                if ($filters['status_kelengkapan'] === 'LENGKAP' && !$isCompleteRow) {
                    continue;
                }
            }

            // Akumulasi ke total dashboard (denominator pasangan!)
            $panelAktivitas['pasangan_wajib_total'] += $allocMandatoryPairs;
            $panelAktivitas['sudah_dikumpulkan'] += $allocSubmittedPairs;
            $panelAktivitas['belum_dikumpulkan'] += max(0, $allocMandatoryPairs - $allocSubmittedPairs);
            $panelAktivitas['terlambat'] += $allocLatePairs;
            $panelAktivitas['perlu_perbaikan'] += $allocRevisionPairs;

            $panelPenilaian['jumlah_cp'] += $matrix['cps']->count();
            $panelPenilaian['jumlah_tp'] += count($matrix['tps']);
            $panelPenilaian['target_slot_sumatif'] += $allocTargetSlots;
            $panelPenilaian['slot_sumatif_dipublikasikan'] += $allocPublishedSumatifSlots;
            $panelPenilaian['perangkat_belum_lengkap'] += $allocIncompleteTps;
            $panelPenilaian['pasangan_sumatif_total'] += $allocSumatifPairsTotal;
            $panelPenilaian['pasangan_sumatif_dinilai'] += $allocSumatifPairsGraded;
            $panelPenilaian['menunggu_penilaian'] += $allocWaitingGrading;

            $panelKompetensi['pasangan_siswa_tp_total'] += $allocStudentTpPairs;
            $panelKompetensi['tercapai'] += $allocTercapai;
            $panelKompetensi['perlu_penguatan'] += $allocPenguatan;
            $panelKompetensi['belum_cukup_bukti'] += $allocBelumBukti;
            $panelKompetensi['sudah_remedial'] += $allocRemedial;

            $classMean = count($allocSubjectMeans) > 0
                ? round(array_sum($allocSubjectMeans) / count($allocSubjectMeans), 1)
                : null;

            $rows[] = [
                'key' => $rowKey,
                'id_kelas' => (int) $cs->id_kelas,
                'nama_kelas' => $cs->clas->nama_kelas,
                'id_mapel' => (int) $cs->id_mapel,
                'nama_mapel' => $cs->subject->nama_mapel,
                'id_guru' => $cs->id_guru_mutlak ? (int) $cs->id_guru_mutlak : null,
                'nama_guru' => $teacherNamesJoined,
                'jumlah_siswa' => $studentCount,
                'jumlah_cp' => $matrix['cps']->count(),
                'jumlah_tp' => count($matrix['tps']),
                'target_slot_sumatif' => $allocTargetSlots,
                'published_sumatif_slots' => $allocPublishedSumatifSlots,
                'published_mandatory_tasks' => $publishedMandatory,
                'incomplete_tp_count' => $allocIncompleteTps,
                'aktivitas' => [
                    'has_tasks' => $publishedMandatory > 0,
                    'submitted' => $allocSubmittedPairs,
                    'total_pairs' => $allocMandatoryPairs,
                    'belum_kumpul' => max(0, $allocMandatoryPairs - $allocSubmittedPairs),
                    'terlambat' => $allocLatePairs,
                    'perlu_perbaikan' => $allocRevisionPairs,
                    'persen' => $allocMandatoryPairs > 0 ? round(($allocSubmittedPairs / $allocMandatoryPairs) * 100, 1) : null,
                ],
                'penilaian' => [
                    'has_sumatif' => $allocPublishedSumatifSlots > 0,
                    'graded' => $allocSumatifPairsGraded,
                    'total_pairs' => $allocSumatifPairsTotal,
                    'menunggu_penilaian' => $allocWaitingGrading,
                    'persen' => $allocSumatifPairsTotal > 0 ? round(($allocSumatifPairsGraded / $allocSumatifPairsTotal) * 100, 1) : null,
                    'rata_kelas' => $classMean,
                    'status_rata' => $allocPublishedSumatifSlots === 0
                        ? 'Belum ada tugas'
                        : ($classMean === null ? 'Belum dinilai' : ($allStudentsFinal ? 'Final' : 'Sementara')),
                ],
                'kompetensi' => [
                    'total_pairs' => $allocStudentTpPairs,
                    'tercapai' => $allocTercapai,
                    'perlu_penguatan' => $allocPenguatan,
                    'belum_cukup_bukti' => $allocBelumBukti,
                    'sudah_remedial' => $allocRemedial,
                ],
            ];

            if ($selectedAllocId === $rowKey) {
                $drilldown = [
                    'id_kelas' => (int) $cs->id_kelas,
                    'nama_kelas' => $cs->clas->nama_kelas,
                    'id_mapel' => (int) $cs->id_mapel,
                    'nama_mapel' => $cs->subject->nama_mapel,
                    'nama_guru' => $teacherNamesJoined,
                    'kkm' => $matrix['kkm'],
                    'tps' => $matrix['tps'],
                    'students' => array_values($matrix['students']),
                ];
            }
        }

        if ($panelAktivitas['pasangan_wajib_total'] > 0) {
            $panelAktivitas['persentase_kumpul'] = round(
                ($panelAktivitas['sudah_dikumpulkan'] / $panelAktivitas['pasangan_wajib_total']) * 100,
                1
            );
        }

        if ($panelPenilaian['pasangan_sumatif_total'] > 0) {
            $panelPenilaian['persentase_dinilai'] = round(
                ($panelPenilaian['pasangan_sumatif_dinilai'] / $panelPenilaian['pasangan_sumatif_total']) * 100,
                1
            );
        }

        $policyVersion = SchoolGradingConfig::where('tipe_rapor', 'AKHIR_SEMESTER')
            ->where('is_active', true)
            ->value('policy_version') ?? '2026.1-KM';

        return [
            'scope_mode' => $scopeMode,
            'academic_year' => $academicYear,
            'semester' => $semester,
            'policy_version' => $policyVersion,
            'generated_at' => now()->format('Y-m-d H:i:s'),
            'allowed_classes' => $allowedClasses->map(fn ($c) => [
                'id_kelas' => $c->id_kelas,
                'nama_kelas' => $c->nama_kelas,
            ])->values(),
            'panel_aktivitas' => $panelAktivitas,
            'panel_penilaian' => $panelPenilaian,
            'panel_kompetensi' => $panelKompetensi,
            'rows' => $rows,
            'drilldown' => $drilldown,
        ];
    }
}
