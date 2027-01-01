<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\StudentDailyAttendance;
use App\Models\StudentReportWalasNote;
use App\Models\Subject;
use App\Models\VocationalProgram;
use Illuminate\Support\Collection;

class ReportPrintService
{
    protected GradingService $gradingService;

    public function __construct(?GradingService $gradingService = null)
    {
        $this->gradingService = $gradingService ?? new GradingService();
    }

    /**
     * Konversi nilai angka (0–100) ke kata terbilang Bahasa Indonesia baku berspasi rapi.
     */
    public function terbilangNilai(?int $angka): string
    {
        if ($angka === null) {
            return '-';
        }
        if ($angka <= 0) {
            return 'Nol';
        }
        if ($angka >= 100) {
            return 'Seratus';
        }

        $units = [
            '', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima',
            'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas',
        ];

        if ($angka < 12) {
            return $units[$angka];
        }
        if ($angka < 20) {
            return $units[$angka - 10] . ' Belas';
        }

        $tens = (int) floor($angka / 10);
        $rem = $angka % 10;

        return $units[$tens] . ' Puluh' . ($rem > 0 ? ' ' . $units[$rem] : '');
    }

    /**
     * Predikat KHS STS berbasis KKM sekolah.
     * < KKM = Kurang; sepertiga awal >= KKM = Cukup; sisanya = Baik.
     */
    public function predikatKhs(?int $nilai, int $kkm): string
    {
        if ($nilai === null) {
            return '-';
        }
        if ($nilai < $kkm) {
            return 'Kurang';
        }

        $span = max(1, (int) floor((100 - $kkm) / 3));
        if ($nilai <= ($kkm + $span)) {
            return 'Cukup';
        }

        return 'Baik';
    }

    /**
     * Pemetaan tingkat kelas ke Fase Kurikulum Merdeka.
     */
    public function resolveFase(?string $tingkat): string
    {
        $t = strtoupper(trim((string) $tingkat));
        return match ($t) {
            'XI', 'XII', '11', '12' => 'F',
            default => 'E',
        };
    }

    /**
     * Kelompok resmi mapel pada KHS ('UMUM', 'KEJURUAN', 'DASAR_KEAHLIAN').
     */
    public function resolveSubjectGroup(Subject $subject): string
    {
        $explicit = strtoupper(trim((string) ($subject->kelompok_rapor ?? '')));
        if (in_array($explicit, ['UMUM', 'KEJURUAN', 'DASAR_KEAHLIAN'], true)) {
            return $explicit;
        }

        $kat = mb_strtolower(trim((string) ($subject->kategori_mapel ?? '')));
        if (!empty($subject->grup_rapor_produktif) || str_contains($kat, 'dasar')) {
            return 'DASAR_KEAHLIAN';
        }
        if (str_contains($kat, 'kejuruan') || str_contains($kat, 'produktif')) {
            return 'KEJURUAN';
        }

        return 'UMUM';
    }

    /**
     * Rentang tanggal semester untuk penarikan absensi harian SI-Absensi -> LMS.
     */
    public function getSemesterDateBounds(string $academicYear, string $semester, ?string $cutoffDate = null): array
    {
        preg_match_all('/\d{4}/', $academicYear, $matches);
        $years = $matches[0] ?? [];
        $startYear = isset($years[0]) ? (int) $years[0] : (int) date('Y');
        $endYear = isset($years[1]) ? (int) $years[1] : ($startYear + 1);

        $sem = strtoupper(trim($semester));
        if ($sem === 'GENAP') {
            $start = "{$endYear}-01-01";
            $defaultEnd = "{$endYear}-06-30";
        } else {
            $start = "{$startYear}-07-01";
            $defaultEnd = "{$startYear}-12-31";
        }

        $end = $cutoffDate ? substr(trim($cutoffDate), 0, 10) : $defaultEnd;
        if ($end < $start) {
            $end = $start;
        }

        return [$start, $end];
    }

    /**
     * Hitung S/I/A otomatis dari student_daily_attendances hingga tanggal cut-off,
     * dengan dukungan override manual dari Wali Kelas / Admin.
     */
    public function getStudentAbsenceSummary(
        int $idSiswa,
        string $academicYear,
        string $semester,
        ?string $cutoffDate = null,
        ?StudentReportWalasNote $note = null
    ): array {
        [$startDate, $endDate] = $this->getSemesterDateBounds($academicYear, $semester, $cutoffDate);

        $rows = StudentDailyAttendance::where('id_siswa', $idSiswa)
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->get(['status']);

        $rawSakit = $rows->where('status', 'SAKIT')->count();
        $rawIzin = $rows->where('status', 'IZIN')->count();
        $rawAlpa = $rows->where('status', 'ALPA')->count();

        return [
            'sakit' => $note && $note->sakit_override !== null ? (int) $note->sakit_override : $rawSakit,
            'izin' => $note && $note->izin_override !== null ? (int) $note->izin_override : $rawIzin,
            'alpa' => $note && $note->alpa_override !== null ? (int) $note->alpa_override : $rawAlpa,
            'raw_sakit' => $rawSakit,
            'raw_izin' => $rawIzin,
            'raw_alpa' => $rawAlpa,
            'start_date' => $startDate,
            'cutoff_date' => $endDate,
        ];
    }

    /**
     * Membersihkan array ekstrakurikuler dari baris kosong, '0', atau '-'.
     */
    public function sanitizeEkstrakurikuler(?array $items): array
    {
        if (empty($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $nama = trim((string) ($item['nama'] ?? ''));
            $ket = trim((string) ($item['keterangan'] ?? ''));
            if ($nama === '' || $nama === '0' || $nama === '-') {
                continue;
            }
            $clean[] = [
                'nama' => $nama,
                'keterangan' => $ket !== '' ? $ket : "Mengikuti kegiatan {$nama} dengan baik.",
            ];
        }

        return $clean;
    }

    /**
     * Membangun payload lengkap untuk cetak Rapor Bayangan / KHS STS (14 baris / sub-mapel terpisah).
     */
    public function buildKhsStsPayload(int $idKelas, ?int $onlySiswaId = null): array
    {
        $setting = AppSetting::current();
        $academicYear = $setting->academic_year ?? '2026/2027';
        $semester = $setting->active_semester ?? 'GANJIL';

        $kelas = Clas::with('waliKelas:id_guru,nama_guru,kode_guru')->findOrFail($idKelas);
        $students = Student::where('id_kelas', $idKelas)
            ->orderBy('nama_siswa')
            ->get();

        $classSubjects = $this->getSortedClassSubjects($idKelas);

        // Hitung nilai STS seluruh siswa di kelas untuk semua mapel terpisah (basis peringkat 14 mapel)
        $scoreSource = strtoupper((string) ($setting->khs_score_source ?? 'SKEMA_AKTIF'));
        $scoresByMapel = [];
        foreach ($classSubjects as $cs) {
            $calc = $this->gradingService->calculateMidSemesterGrades($idKelas, (int) $cs->id_mapel);
            $map = [];
            foreach ($calc['students'] ?? [] as $row) {
                $val = $scoreSource === 'MURNI_STS'
                    ? ($row['sts'] ?? null)
                    : ($row['nilai_rapor'] ?? $row['sts'] ?? null);
                $map[(int) $row['id_siswa']] = $val !== null ? (int) round((float) $val) : null;
            }
            $scoresByMapel[(int) $cs->id_mapel] = $map;
        }

        $rankMap = $this->computeUngroupedClassRanks($students, $classSubjects, $scoresByMapel);

        $notesMap = StudentReportWalasNote::whereIn('id_siswa', $students->pluck('id_siswa'))
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->where('periode', 'STS')
            ->get()
            ->keyBy('id_siswa');

        $cutoffDate = $setting->sts_attendance_cutoff_date?->format('Y-m-d')
            ?? $setting->sts_issue_date?->format('Y-m-d');

        $schoolHeader = $this->buildSchoolHeader($setting, $kelas, 'STS');

        $targetStudents = $onlySiswaId
            ? $students->where('id_siswa', $onlySiswaId)->values()
            : $students;

        $reports = $targetStudents->map(function (Student $student) use (
            $classSubjects,
            $scoresByMapel,
            $rankMap,
            $notesMap,
            $academicYear,
            $semester,
            $cutoffDate
        ) {
            $sid = (int) $student->id_siswa;
            $note = $notesMap->get($sid);
            $absence = $this->getStudentAbsenceSummary($sid, $academicYear, $semester, $cutoffDate, $note);

            $groups = [
                'UMUM' => [],
                'KEJURUAN' => [],
                'DASAR_KEAHLIAN' => [],
            ];

            foreach ($classSubjects as $cs) {
                $subj = $cs->subject;
                $groupKey = $this->resolveSubjectGroup($subj);
                $nilai = $scoresByMapel[(int) $subj->id_mapel][$sid] ?? null;
                $kkm = (int) ($subj->kkm ?? 75);

                $groups[$groupKey][] = [
                    'id_mapel' => (int) $subj->id_mapel,
                    'nama_mapel' => $subj->nama_resmi_rapor ?: $subj->nama_mapel,
                    'kkm' => $kkm,
                    'nilai' => $nilai,
                    'terbilang' => $this->terbilangNilai($nilai),
                    'predikat' => $this->predikatKhs($nilai, $kkm),
                ];
            }

            return [
                'student' => [
                    'id_siswa' => $sid,
                    'nama_siswa' => $student->nama_siswa,
                    'nis' => $student->nis,
                    'nisn' => $student->nisn ?: '-',
                ],
                'groups' => [
                    ['roman' => 'I', 'title' => 'Kelompok Mata Pelajaran Umum', 'rows' => $groups['UMUM']],
                    ['roman' => 'II', 'title' => 'Kelompok Mata Pelajaran Kejuruan', 'rows' => $groups['KEJURUAN']],
                    ['roman' => 'III', 'title' => 'Dasar Program Keahlian', 'rows' => $groups['DASAR_KEAHLIAN']],
                ],
                'catatan_walas' => $note?->catatan_walas ?: '',
                'kepribadian' => [
                    'kelakuan' => $note?->kelakuan ?: 'B',
                    'kerajinan' => $note?->kerajinan ?: 'B',
                    'kerapihan' => $note?->kerapihan ?: 'B',
                ],
                'peringkat' => $rankMap[$sid] ?? null,
                'total_siswa' => count($rankMap),
                'kehadiran' => $absence,
            ];
        })->values()->all();

        return [
            'header' => $schoolHeader,
            'reports' => $reports,
        ];
    }

    /**
     * Membangun payload lengkap untuk cetak Rapor Akhir Semester (SAS):
     * - 2 kelompok (Umum & Kejuruan)
     * - Sub-mapel dengan grup_rapor_produktif digabung ke 1 baris rata-rata + daftar rincian sub-mapel
     * - Peringkat tetap dihitung dari seluruh mapel sebelum digabung
     */
    public function buildRaporAkhirPayload(int $idKelas, ?int $onlySiswaId = null): array
    {
        $setting = AppSetting::current();
        $academicYear = $setting->academic_year ?? '2026/2027';
        $semester = $setting->active_semester ?? 'GANJIL';

        $kelas = Clas::with('waliKelas:id_guru,nama_guru,kode_guru')->findOrFail($idKelas);
        $students = Student::where('id_kelas', $idKelas)
            ->orderBy('nama_siswa')
            ->get();

        $classSubjects = $this->getSortedClassSubjects($idKelas);
        $scoresByMapel = [];
        $tpDraftsByMapel = [];

        foreach ($classSubjects as $cs) {
            $calc = $this->gradingService->calculateEndSemesterGrades($idKelas, (int) $cs->id_mapel);
            $scoreMap = [];
            $draftMap = [];
            foreach ($calc['students'] ?? [] as $row) {
                $sid = (int) $row['id_siswa'];
                $val = $row['nilai_rapor'] ?? null;
                $scoreMap[$sid] = $val !== null ? (int) round((float) $val) : null;
                $draftMap[$sid] = (string) ($row['deskripsi_capaian_draft'] ?? '');
            }
            $scoresByMapel[(int) $cs->id_mapel] = $scoreMap;
            $tpDraftsByMapel[(int) $cs->id_mapel] = $draftMap;
        }

        // Peringkat kelas dihitung dari SEMUA mapel sebelum digabung (keputusan grill-me A3)
        $rankMap = $this->computeUngroupedClassRanks($students, $classSubjects, $scoresByMapel);

        // Saved ReportCards (bisa hasil tinjauan Guru Mapel atau edit langsung oleh Admin)
        $savedCards = ReportCard::whereIn('id_siswa', $students->pluck('id_siswa'))
            ->whereIn('id_class_subject', $classSubjects->pluck('id_class_subject'))
            ->get()
            ->groupBy('id_siswa');

        // Ambil seluruh CP per mapel untuk tahun ajaran & semester aktif
        $cpsByMapel = CurriculumCp::whereIn('id_mapel', $classSubjects->pluck('id_mapel')->unique())
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->orderBy('urutan')
            ->orderBy('id_cp')
            ->get()
            ->groupBy('id_mapel');

        $notesMap = StudentReportWalasNote::whereIn('id_siswa', $students->pluck('id_siswa'))
            ->where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->where('periode', 'SAS')
            ->get()
            ->keyBy('id_siswa');

        $cutoffDate = $setting->sas_attendance_cutoff_date?->format('Y-m-d')
            ?? $setting->sas_issue_date?->format('Y-m-d');

        $schoolHeader = $this->buildSchoolHeader($setting, $kelas, 'SAS');
        $cpMode = strtoupper((string) ($setting->rapor_cp_mode ?? 'CP_SEMESTER'));

        $targetStudents = $onlySiswaId
            ? $students->where('id_siswa', $onlySiswaId)->values()
            : $students;

        $reports = $targetStudents->map(function (Student $student) use (
            $classSubjects,
            $scoresByMapel,
            $tpDraftsByMapel,
            $savedCards,
            $cpsByMapel,
            $rankMap,
            $notesMap,
            $academicYear,
            $semester,
            $cutoffDate,
            $cpMode
        ) {
            $sid = (int) $student->id_siswa;
            $note = $notesMap->get($sid);
            $absence = $this->getStudentAbsenceSummary($sid, $academicYear, $semester, $cutoffDate, $note);
            $studentCards = ($savedCards->get($sid) ?? collect())->keyBy('id_class_subject');

            // Susun baris Rapor Akhir: Umum & Kejuruan (DASAR_KEAHLIAN masuk ke Kejuruan)
            $groupedBuckets = [
                'UMUM' => [],
                'KEJURUAN' => [],
            ];

            foreach ($classSubjects as $cs) {
                $subj = $cs->subject;
                $rawGroup = $this->resolveSubjectGroup($subj);
                $bucketKey = $rawGroup === 'UMUM' ? 'UMUM' : 'KEJURUAN';

                $grupName = !empty($subj->grup_rapor_produktif) ? trim((string) $subj->grup_rapor_produktif) : null;
                $rowKey = $grupName ? ('grup:' . mb_strtolower($grupName)) : ('mapel:' . $subj->id_mapel);

                if (!isset($groupedBuckets[$bucketKey][$rowKey])) {
                    $groupedBuckets[$bucketKey][$rowKey] = [
                        'row_key' => $rowKey,
                        'primary_id_class_subject' => (int) $cs->id_class_subject,
                        'primary_id_mapel' => (int) $subj->id_mapel,
                        'nama_mapel' => $grupName ?: ($subj->nama_resmi_rapor ?: $subj->nama_mapel),
                        'is_grouped' => (bool) $grupName,
                        'sub_mapels' => [],
                    ];
                }

                $nilaiSub = $scoresByMapel[(int) $subj->id_mapel][$sid] ?? null;
                $savedCard = $studentCards->get($cs->id_class_subject);

                $groupedBuckets[$bucketKey][$rowKey]['sub_mapels'][] = [
                    'id_class_subject' => (int) $cs->id_class_subject,
                    'id_mapel' => (int) $subj->id_mapel,
                    'nama_resmi' => $subj->nama_resmi_rapor ?: $subj->nama_mapel,
                    'nilai' => $nilaiSub,
                    'saved_deskripsi' => $savedCard?->deskripsi_capaian,
                    'tp_draft' => $tpDraftsByMapel[(int) $subj->id_mapel][$sid] ?? '',
                ];
            }

            $finalizeRows = function (array $bucketRows) use ($cpsByMapel, $cpMode): array {
                $out = [];
                foreach ($bucketRows as $entry) {
                    $subs = $entry['sub_mapels'];
                    $validScores = array_values(array_filter(array_column($subs, 'nilai'), fn ($v) => $v !== null));
                    $nilaiAkhir = count($validScores) > 0
                        ? (int) round(array_sum($validScores) / count($validScores))
                        : null;

                    // Resolusi Capaian Kompetensi (ReportCard edit Guru/Admin -> TP/CP semester)
                    $deskripsi = $this->resolveCapaianDescription($subs, $cpsByMapel, $cpMode);

                    $out[] = [
                        'id_class_subject' => $entry['primary_id_class_subject'],
                        'id_mapel' => $entry['primary_id_mapel'],
                        'nama_mapel' => $entry['nama_mapel'],
                        'nilai_akhir' => $nilaiAkhir,
                        'capaian_kompetensi' => $deskripsi,
                        'is_grouped' => $entry['is_grouped'] && count($subs) > 1,
                        'sub_mapels' => ($entry['is_grouped'] && count($subs) > 1)
                            ? array_map(fn ($s) => [
                                'nama_resmi' => $s['nama_resmi'],
                                'nilai' => $s['nilai'],
                            ], $subs)
                            : [],
                    ];
                }
                return $out;
            };

            $ekskul = $this->sanitizeEkstrakurikuler($note?->ekstrakurikuler);
            $rank = $rankMap[$sid] ?? null;
            $prestasiLines = [];
            if ($rank !== null) {
                $prestasiLines[] = "Peringkat ke - {$rank}";
            }
            if (!empty($note?->prestasi_catatan)) {
                $prestasiLines[] = trim((string) $note->prestasi_catatan);
            }

            return [
                'student' => [
                    'id_siswa' => $sid,
                    'nama_siswa' => $student->nama_siswa,
                    'nis' => $student->nis,
                    'nisn' => $student->nisn ?: '-',
                ],
                'umum_rows' => $finalizeRows($groupedBuckets['UMUM']),
                'kejuruan_rows' => $finalizeRows($groupedBuckets['KEJURUAN']),
                'ekstrakurikuler' => $ekskul,
                'ketidakhadiran' => $absence,
                'prestasi_lines' => $prestasiLines,
                'peringkat' => $rank,
                'total_siswa' => count($rankMap),
            ];
        })->values()->all();

        return [
            'header' => $schoolHeader,
            'reports' => $reports,
        ];
    }

    protected function getSortedClassSubjects(int $idKelas): Collection
    {
        return ClassSubject::with('subject')
            ->where('id_kelas', $idKelas)
            ->get()
            ->filter(fn ($cs) => $cs->subject !== null)
            ->unique('id_mapel')
            ->sortBy(function ($cs) {
                $group = $this->resolveSubjectGroup($cs->subject);
                $groupWeight = match ($group) {
                    'UMUM' => 1,
                    'KEJURUAN' => 2,
                    default => 3,
                };
                $order = (int) ($cs->subject->urutan_rapor ?? 99);
                $name = mb_strtolower((string) ($cs->subject->nama_resmi_rapor ?: $cs->subject->nama_mapel));
                return sprintf('%d-%04d-%s', $groupWeight, $order, $name);
            })
            ->values();
    }

    protected function computeUngroupedClassRanks(Collection $students, Collection $classSubjects, array $scoresByMapel): array
    {
        $totals = [];
        foreach ($students as $student) {
            $sid = (int) $student->id_siswa;
            $sum = 0;
            $cnt = 0;
            foreach ($classSubjects as $cs) {
                $val = $scoresByMapel[(int) $cs->id_mapel][$sid] ?? null;
                if ($val !== null) {
                    $sum += $val;
                    $cnt++;
                }
            }
            $totals[] = [
                'id_siswa' => $sid,
                'nama_siswa' => $student->nama_siswa,
                'sum' => $sum,
                'avg' => $cnt > 0 ? ($sum / $cnt) : 0.0,
            ];
        }

        usort($totals, function ($a, $b) {
            if ($b['sum'] !== $a['sum']) {
                return $b['sum'] <=> $a['sum'];
            }
            if ($b['avg'] !== $a['avg']) {
                return $b['avg'] <=> $a['avg'];
            }
            return strcmp((string) $a['nama_siswa'], (string) $b['nama_siswa']);
        });

        $rankMap = [];
        foreach ($totals as $idx => $row) {
            $rankMap[$row['id_siswa']] = $idx + 1;
        }

        return $rankMap;
    }

    protected function resolveCapaianDescription(array $subs, Collection $cpsByMapel, string $cpMode): string
    {
        // 1. Prioritaskan deskripsi yang sudah disimpan/diedit Guru atau Admin di ReportCard
        foreach ($subs as $sub) {
            $saved = trim((string) ($sub['saved_deskripsi'] ?? ''));
            if ($saved !== '') {
                return $saved;
            }
        }

        // 2. Jika mode TP_PERSONAL dan draft TP valid tersedia
        if ($cpMode === 'TP_PERSONAL') {
            $tpParts = [];
            foreach ($subs as $sub) {
                $draft = trim((string) ($sub['tp_draft'] ?? ''));
                if ($draft !== '' && !str_starts_with($draft, 'Belum cukup bukti')) {
                    $tpParts[] = $draft;
                }
            }
            if (!empty($tpParts)) {
                return implode("\n", array_unique($tpParts));
            }
        }

        // 3. Auto-ambil langsung dari daftar CP semester pada mapel / sub-mapel terkait
        $cpLines = [];
        foreach ($subs as $sub) {
            $cps = $cpsByMapel->get($sub['id_mapel'], collect());
            foreach ($cps as $cp) {
                $desc = trim((string) ($cp->deskripsi_cp ?? ''));
                if ($desc === '') {
                    continue;
                }
                $elemen = trim((string) ($cp->elemen ?? ''));
                $line = $elemen !== '' ? "Aspek {$elemen}, {$desc}" : $desc;
                $cpLines[] = $line;
            }
        }

        $cpLines = array_values(array_unique($cpLines));
        if (!empty($cpLines)) {
            return implode("\n", $cpLines);
        }

        // 4. Fallback terakhir ke draft TP jika CP kosong
        foreach ($subs as $sub) {
            $draft = trim((string) ($sub['tp_draft'] ?? ''));
            if ($draft !== '') {
                return $draft;
            }
        }

        return '-';
    }

    protected function buildSchoolHeader(AppSetting $setting, Clas $kelas, string $periode): array
    {
        $academicYear = $setting->academic_year ?? '2026/2027';
        $semester = strtoupper((string) ($setting->active_semester ?? 'GANJIL'));
        $semesterDisplay = $semester === 'GENAP' ? 'II (Genap)' : 'I (Ganjil)';
        $semesterKhs = $semester === 'GENAP' ? 'II (Dua)' : 'I (Satu)';

        $jurusanCode = strtoupper(trim((string) ($kelas->jurusan ?? '')));
        $vocational = $jurusanCode !== ''
            ? VocationalProgram::whereRaw('UPPER(kode_jurusan) = ?', [$jurusanCode])->first()
            : null;

        $city = trim((string) ($setting->report_city ?? '')) ?: 'Bekasi';
        $issueDate = $periode === 'STS'
            ? ($setting->sts_issue_date?->locale('id')->translatedFormat('d F Y') ?? now()->locale('id')->translatedFormat('d F Y'))
            : ($setting->sas_issue_date?->locale('id')->translatedFormat('d F Y') ?? now()->locale('id')->translatedFormat('d F Y'));

        return [
            'school_official_name' => $setting->school_official_name ?: 'SEKOLAH MENENGAH KEJURUAN 11 MARET',
            'school_sub_name' => $setting->school_sub_name ?: ($setting->branch_name ?: 'SMK 11 MARET'),
            'school_address' => $setting->school_address ?: 'Jl. Raya Imam Bonjol Telaga Sakinah, Telaga Murni, Cikarang Barat, Kab. Bekasi',
            'school_phone' => $setting->school_phone ?: '(021) 89110523',
            'school_logo_url' => '/images/logo-smk11maret.png',
            'left_logo_url' => $setting->left_logo_path ? ('/storage/' . ltrim($setting->left_logo_path, '/')) : '/images/logo-smk11maret.png',
            'city' => $city,
            'issue_date_formatted' => $issueDate,
            'principal_name' => $setting->principal_name ?: 'REZA PATRIOTA PUTRA, S.Kom',
            'principal_nip' => $setting->principal_nip ?: null,
            'wali_kelas_name' => $kelas->waliKelas?->nama_guru ?? 'Wali Kelas',
            'id_kelas' => (int) $kelas->id_kelas,
            'nama_kelas_operasional' => $kelas->nama_kelas,
            'nama_kelas_resmi' => $kelas->official_report_name,
            'fase' => $this->resolveFase($kelas->tingkat),
            'academic_year' => str_replace('/', ' - ', $academicYear),
            'academic_year_raw' => $academicYear,
            'semester' => $semester,
            'semester_khs_label' => $semesterKhs,
            'semester_rapor_label' => $semesterDisplay,
            'bidang_keahlian' => $vocational?->bidang_keahlian ?: 'Teknologi dan Rekayasa',
            'program_keahlian' => $vocational?->program_keahlian ?: ($kelas->jurusan ?: '-'),
            'konsentrasi_keahlian' => $vocational?->konsentrasi_keahlian ?: ($kelas->jurusan ?: '-'),
        ];
    }
}
