<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\GradeConfig;
use App\Models\ReportCard;
use App\Models\SchoolGradingConfig;
use App\Models\Student;
use App\Models\StudentReportWalasNote;
use App\Models\User;
use App\Services\ReportPrintService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdminConfigController extends Controller
{
    public function gradeConfigIndex()
    {
        $config = GradeConfig::firstOrCreate(
            ['id' => 1],
            ['bobot_formatif' => 0, 'bobot_sumatif' => 100, 'bobot_absensi' => 0]
        );

        $midConfig = SchoolGradingConfig::firstOrCreate(
            ['tipe_rapor' => 'TENGAH_SEMESTER'],
            [
                'skema_penilaian' => 'MURNI_TP',
                'bobot_sumatif_tp' => 100,
                'bobot_absensi' => 0,
                'bobot_formatif' => 0,
                'bobot_sts' => 0,
                'bobot_sas' => 0,
                'bobot_tugas' => 0,
                'kebijakan_remedial' => 'BATAS_KKTP',
                'policy_version' => '2026.1-KM',
                'is_active' => true,
            ]
        );

        $endConfig = SchoolGradingConfig::firstOrCreate(
            ['tipe_rapor' => 'AKHIR_SEMESTER'],
            [
                'skema_penilaian' => 'MURNI_TP',
                'bobot_sumatif_tp' => 100,
                'bobot_absensi' => 0,
                'bobot_formatif' => 0,
                'bobot_sts' => 0,
                'bobot_sas' => 0,
                'bobot_tugas' => 0,
                'kebijakan_remedial' => 'BATAS_KKTP',
                'policy_version' => '2026.1-KM',
                'is_active' => true,
            ]
        );

        $staffUsers = User::whereIn('role', ['ADMIN', 'TEACHER'])
            ->orderBy('role')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'can_monitor_curriculum', 'monitoring_class_ids']);

        $activeClasses = Clas::where('is_active', true)
            ->orderBy('nama_kelas')
            ->get(['id_kelas', 'nama_kelas']);

        return Inertia::render('Admin/GradeConfig', [
            'gradeConfig' => $config,
            'midConfig' => $midConfig,
            'endConfig' => $endConfig,
            'staffUsers' => $staffUsers,
            'activeClasses' => $activeClasses,
        ]);
    }

    public function gradeConfigUpdate(Request $request)
    {
        // Mode Kurikulum Merdeka Baru: MURNI_TP atau KOMBINASI_TP_SAS
        if ($request->filled('skema_penilaian') && in_array($request->input('skema_penilaian'), ['MURNI_TP', 'KOMBINASI_TP_SAS'], true)) {
            $skema = $request->input('skema_penilaian');
            $validated = $request->validate([
                'skema_penilaian' => 'required|in:MURNI_TP,KOMBINASI_TP_SAS',
                'kebijakan_remedial' => 'required|in:BATAS_KKTP,NILAI_TERAKHIR,RATA_RATA',
                'policy_version' => 'nullable|string|max:30',
                'mid.bobot_sumatif_tp' => 'nullable|integer|min:0|max:100',
                'mid.bobot_sts' => 'nullable|integer|min:0|max:100',
                'end.bobot_sumatif_tp' => 'nullable|integer|min:0|max:100',
                'end.bobot_sts' => 'nullable|integer|min:0|max:100',
                'end.bobot_sas' => 'nullable|integer|min:0|max:100',
                'pts_input_start' => 'nullable|date',
                'pts_input_end' => 'nullable|date',
                'pas_input_start' => 'nullable|date',
                'pas_input_end' => 'nullable|date',
            ]);

            \App\Models\AppSetting::current()->update([
                'pts_input_start' => $validated['pts_input_start'] ?? null,
                'pts_input_end' => $validated['pts_input_end'] ?? null,
                'pas_input_start' => $validated['pas_input_start'] ?? null,
                'pas_input_end' => $validated['pas_input_end'] ?? null,
            ]);

            if ($skema === 'MURNI_TP') {
                $midTp = 100;
                $midSts = 0;
                $endTp = 100;
                $endSts = 0;
                $endSas = 0;
            } else {
                $midTp = (int) ($validated['mid']['bobot_sumatif_tp'] ?? 70);
                $midSts = (int) ($validated['mid']['bobot_sts'] ?? 30);
                $endTp = (int) ($validated['end']['bobot_sumatif_tp'] ?? 70);
                $endSts = (int) ($validated['end']['bobot_sts'] ?? 0);
                $endSas = (int) ($validated['end']['bobot_sas'] ?? 30);

                if (($midTp + $midSts) !== 100 || ($endTp + $endSts + $endSas) !== 100) {
                    return redirect()->back()->with('error', 'Pada Mode Kombinasi, total bobot Rata-rata TP + STS/SAS masing-masing harus tepat 100%!');
                }
            }

            $policyVer = !empty($validated['policy_version']) ? $validated['policy_version'] : '2026.1-KM';

            DB::transaction(function () use ($skema, $validated, $midTp, $midSts, $endTp, $endSts, $endSas, $policyVer) {
                SchoolGradingConfig::updateOrCreate(
                    ['tipe_rapor' => 'TENGAH_SEMESTER'],
                    [
                        'skema_penilaian' => $skema,
                        'bobot_sumatif_tp' => $midTp,
                        'bobot_sts' => $midSts,
                        'bobot_sas' => 0,
                        'bobot_formatif' => 0,
                        'bobot_absensi' => 0,
                        'bobot_tugas' => 0,
                        'kebijakan_remedial' => $validated['kebijakan_remedial'],
                        'policy_version' => $policyVer,
                        'is_active' => true,
                    ]
                );

                SchoolGradingConfig::updateOrCreate(
                    ['tipe_rapor' => 'AKHIR_SEMESTER'],
                    [
                        'skema_penilaian' => $skema,
                        'bobot_sumatif_tp' => $endTp,
                        'bobot_sts' => $endSts,
                        'bobot_sas' => $endSas,
                        'bobot_formatif' => 0,
                        'bobot_absensi' => 0,
                        'bobot_tugas' => 0,
                        'kebijakan_remedial' => $validated['kebijakan_remedial'],
                        'policy_version' => $policyVer,
                        'is_active' => true,
                    ]
                );

                GradeConfig::updateOrCreate(
                    ['id' => 1],
                    [
                        'bobot_formatif' => 0,
                        'bobot_sumatif' => 100,
                        'bobot_absensi' => 0,
                    ]
                );
            });

            return redirect()->back()->with('success', 'Kebijakan Penilaian Kurikulum Merdeka berhasil disimpan!');
        }

        // Payload Legacy / Kompatibilitas Bobot Klasik
        if ($request->has('mid') && $request->has('end')) {
            $validated = $request->validate([
                'mid.bobot_absensi' => 'required|integer|min:0|max:100',
                'mid.bobot_formatif' => 'required|integer|min:0|max:100',
                'mid.bobot_sts' => 'required|integer|min:0|max:100',
                'mid.bobot_sas' => 'nullable|integer|min:0|max:100',
                'mid.bobot_tugas' => 'nullable|integer|min:0|max:100',
                'end.bobot_absensi' => 'required|integer|min:0|max:100',
                'end.bobot_formatif' => 'required|integer|min:0|max:100',
                'end.bobot_sts' => 'required|integer|min:0|max:100',
                'end.bobot_sas' => 'required|integer|min:0|max:100',
                'end.bobot_tugas' => 'nullable|integer|min:0|max:100',
            ]);

            $midTotal = (int) $validated['mid']['bobot_absensi']
                + (int) $validated['mid']['bobot_formatif']
                + (int) $validated['mid']['bobot_sts']
                + (int) ($validated['mid']['bobot_sas'] ?? 0)
                + (int) ($validated['mid']['bobot_tugas'] ?? 0);

            $endTotal = (int) $validated['end']['bobot_absensi']
                + (int) $validated['end']['bobot_formatif']
                + (int) $validated['end']['bobot_sts']
                + (int) $validated['end']['bobot_sas']
                + (int) ($validated['end']['bobot_tugas'] ?? 0);

            if ($midTotal !== 100 || $endTotal !== 100) {
                return redirect()->back()->with('error', 'Total bobot Tengah Semester dan Akhir Semester masing-masing harus tepat 100%!');
            }

            DB::transaction(function () use ($validated) {
                SchoolGradingConfig::updateOrCreate(
                    ['tipe_rapor' => 'TENGAH_SEMESTER'],
                    [
                        'skema_penilaian' => 'LEGACY_BOBOT',
                        'bobot_absensi' => $validated['mid']['bobot_absensi'],
                        'bobot_formatif' => $validated['mid']['bobot_formatif'],
                        'bobot_sts' => $validated['mid']['bobot_sts'],
                        'bobot_sas' => $validated['mid']['bobot_sas'] ?? 0,
                        'bobot_tugas' => $validated['mid']['bobot_tugas'] ?? 0,
                        'is_active' => true,
                    ]
                );

                SchoolGradingConfig::updateOrCreate(
                    ['tipe_rapor' => 'AKHIR_SEMESTER'],
                    [
                        'skema_penilaian' => 'LEGACY_BOBOT',
                        'bobot_absensi' => $validated['end']['bobot_absensi'],
                        'bobot_formatif' => $validated['end']['bobot_formatif'],
                        'bobot_sts' => $validated['end']['bobot_sts'],
                        'bobot_sas' => $validated['end']['bobot_sas'],
                        'bobot_tugas' => $validated['end']['bobot_tugas'] ?? 0,
                        'is_active' => true,
                    ]
                );

                GradeConfig::updateOrCreate(
                    ['id' => 1],
                    [
                        'bobot_formatif' => $validated['end']['bobot_formatif'],
                        'bobot_sumatif' => (int) $validated['end']['bobot_sts'] + (int) $validated['end']['bobot_sas'],
                        'bobot_absensi' => $validated['end']['bobot_absensi'],
                    ]
                );
            });

            return redirect()->back()->with('success', 'Konfigurasi bobot Tengah Semester & Akhir Semester berhasil disimpan!');
        }

        $request->validate([
            'bobot_formatif' => 'required|integer|min:0|max:100',
            'bobot_sumatif' => 'required|integer|min:0|max:100',
            'bobot_absensi' => 'required|integer|min:0|max:100',
        ]);

        if (($request->bobot_formatif + $request->bobot_sumatif + $request->bobot_absensi) !== 100) {
            return redirect()->back()->with('error', 'Total bobot harus tepat 100%');
        }

        GradeConfig::updateOrCreate(
            ['id' => 1],
            [
                'bobot_formatif' => $request->bobot_formatif,
                'bobot_sumatif' => $request->bobot_sumatif,
                'bobot_absensi' => $request->bobot_absensi,
            ]
        );

        return redirect()->back()->with('success', 'Konfigurasi Bobot Nilai berhasil disimpan.');
    }

    /**
     * Pengaturan otorisasi server-side kewenangan Admin Kurikulum & cakupan kelas monitoring.
     */
    public function updateCurriculumPermission(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'can_monitor_curriculum' => 'required|boolean',
            'monitoring_class_ids' => 'nullable|array',
            'monitoring_class_ids.*' => 'integer|exists:classes,id_kelas',
        ]);

        $targetUser = User::whereIn('role', ['ADMIN', 'TEACHER'])->findOrFail($validated['user_id']);
        $targetUser->update([
            'can_monitor_curriculum' => (bool) $validated['can_monitor_curriculum'],
            'monitoring_class_ids' => !empty($validated['monitoring_class_ids'])
                ? array_values(array_map('intval', $validated['monitoring_class_ids']))
                : null,
        ]);

        return back()->with('success', "Kewenangan monitoring kurikulum untuk {$targetUser->name} berhasil diperbarui.");
    }

    /**
     * Pengesahan / Penguncian / Pembukaan Kunci Rapor Mapel oleh pihak berwenang (dengan alasan & validasi kelengkapan).
     */
    public function updateReportCardApproval(Request $request)
    {
        $actor = Auth::user();
        if (!$actor->canMonitorCurriculum()) {
            abort(403, 'Anda tidak memiliki kewenangan mengesahkan atau membuka kunci rapor.');
        }

        $validated = $request->validate([
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
            'id_mapel' => 'required|integer|exists:subjects,id_mapel',
            'action' => 'required|in:DISAHKAN,DIKUNCI,BUKA_KUNCI',
            'unlock_reason' => 'required_if:action,BUKA_KUNCI|nullable|string|min:5|max:255',
        ]);

        $allowedIds = $actor->allowedMonitoringClassIds();
        if (is_array($allowedIds) && !in_array((int) $validated['id_kelas'], $allowedIds, true)) {
            abort(403, 'Kelas berada di luar cakupan kewenangan Anda.');
        }

        $csIds = ClassSubject::where('id_kelas', $validated['id_kelas'])
            ->where('id_mapel', $validated['id_mapel'])
            ->pluck('id_class_subject');

        if ($csIds->isEmpty()) {
            abort(404, 'Alokasi kelas dan mata pelajaran tidak ditemukan.');
        }

        $cards = ReportCard::whereIn('id_class_subject', $csIds)->get();
        if ($cards->isEmpty()) {
            return back()->with('error', 'Guru mapel belum mengajukan draf rapor untuk kelas & mata pelajaran ini.');
        }

        if (in_array($validated['action'], ['DISAHKAN', 'DIKUNCI'], true)) {
            $hasIncomplete = $cards->contains(fn ($c) => $c->status_kelengkapan !== 'LENGKAP');
            if ($hasIncomplete) {
                return back()->with('error', 'Rapor belum dapat disahkan/dikunci sebagai final karena masih ada bukti penilaian wajib TP yang berstatus Sementara.');
            }
        }

        foreach ($cards as $card) {
            if ($validated['action'] === 'BUKA_KUNCI') {
                $card->update([
                    'status_approval' => 'DRAFT',
                    'locked_at' => null,
                    'locked_by' => null,
                    'unlock_reason' => $validated['unlock_reason'],
                ]);
            } else {
                $card->update([
                    'status_approval' => $validated['action'],
                    'locked_at' => $validated['action'] === 'DIKUNCI' ? now() : $card->locked_at,
                    'locked_by' => $validated['action'] === 'DIKUNCI' ? $actor->id : $card->locked_by,
                ]);
            }
        }

        return back()->with('success', "Status rapor berhasil diperbarui menjadi {$validated['action']}.");
    }

    public function timeline()
    {
        return Inertia::render('Admin/Placeholder', [
            'title' => 'Timeline & Kalender Akademik',
            'description' => 'Fitur penjadwalan timeline (lock nilai, UTS/UAS) sedang dalam tahap pengembangan.'
        ]);
    }

    public function rapor(Request $request)
    {
        $classes = \App\Models\Clas::where('is_active', true)
            ->orderBy('nama_kelas')
            ->get(['id_kelas', 'nama_kelas', 'tingkat']);

        $selectedKelasId = $request->filled('id_kelas')
            ? (int) $request->input('id_kelas')
            : ($classes->first()?->id_kelas ?? null);

        $tipe = strtoupper((string) $request->input('tipe', 'SAS'));
        if (!in_array($tipe, ['STS', 'SAS'], true)) {
            $tipe = 'SAS';
        }

        $setting = \App\Models\AppSetting::current();
        $legerSubjects = [];
        $legerRows = [];

        if ($selectedKelasId) {
            $classSubjects = \App\Models\ClassSubject::with('subject')
                ->where('id_kelas', $selectedKelasId)
                ->get()
                ->filter(fn ($cs) => $cs->subject !== null)
                ->sortBy(fn ($cs) => $cs->subject->official_report_name)
                ->values();

            $students = \App\Models\Student::where('id_kelas', $selectedKelasId)
                ->orderBy('nama_siswa')
                ->get(['id_siswa', 'nis', 'nama_siswa']);

            $gradingService = new \App\Services\GradingService();
            $scoresBySubject = [];
            $groupedColumns = [];

            foreach ($classSubjects as $cs) {
                $subj = $cs->subject;
                $grupName = !empty($subj->grup_rapor_produktif) ? trim((string) $subj->grup_rapor_produktif) : null;
                $colKey = $grupName ? ('grup:' . mb_strtolower($grupName)) : ('mapel:' . $subj->id_mapel);

                if (!isset($groupedColumns[$colKey])) {
                    $officialName = $grupName ?: ($subj->nama_resmi_rapor ?: $subj->nama_mapel);
                    $groupedColumns[$colKey] = [
                        'col_key' => $colKey,
                        'id_mapel' => $subj->id_mapel,
                        'nama_singkat' => $grupName ?: $subj->nama_mapel,
                        'nama_resmi' => $officialName,
                        'kkm' => (int) ($subj->kkm ?? 75),
                        'is_grouped_produktif' => (bool) $grupName,
                        'sub_mapel_ids' => [],
                        'sub_mapel_names' => [],
                    ];
                }

                if (in_array((int) $subj->id_mapel, $groupedColumns[$colKey]['sub_mapel_ids'], true)) {
                    continue;
                }

                $groupedColumns[$colKey]['sub_mapel_ids'][] = (int) $subj->id_mapel;
                $groupedColumns[$colKey]['sub_mapel_names'][] = $subj->nama_mapel;

                $calc = $tipe === 'STS'
                    ? $gradingService->calculateMidSemesterGrades($selectedKelasId, $subj->id_mapel)
                    : $gradingService->calculateEndSemesterGrades($selectedKelasId, $subj->id_mapel);

                $map = [];
                foreach ($calc['students'] ?? [] as $st) {
                    $val = $tipe === 'STS' ? ($st['nilai_sts'] ?? null) : ($st['nilai_rapor'] ?? null);
                    $map[(int) $st['id_siswa']] = $val !== null ? (int) round($val) : null;
                }
                $scoresBySubject[(int) $subj->id_mapel] = $map;
            }

            $legerSubjects = array_values(array_map(function ($col) {
                $col['total_sub_mapel'] = count($col['sub_mapel_ids']);
                return $col;
            }, $groupedColumns));

            foreach ($students as $s) {
                $nilaiMap = [];
                $kelengkapanMap = [];
                $sum = 0;
                $cnt = 0;
                foreach ($legerSubjects as $ls) {
                    $subScores = [];
                    foreach ($ls['sub_mapel_ids'] as $subId) {
                        $val = $scoresBySubject[$subId][$s->id_siswa] ?? null;
                        if ($val !== null) {
                            $subScores[] = $val;
                        }
                    }

                    $filledCount = count($subScores);
                    $totalCount = count($ls['sub_mapel_ids']);
                    $v = $filledCount > 0 ? (int) round(array_sum($subScores) / $filledCount) : null;

                    $nilaiMap[$ls['id_mapel']] = $v;
                    $kelengkapanMap[$ls['id_mapel']] = [
                        'filled' => $filledCount,
                        'total' => $totalCount,
                    ];

                    if ($v !== null) {
                        $sum += $v;
                        $cnt++;
                    }
                }
                $legerRows[] = [
                    'id_siswa' => $s->id_siswa,
                    'nis' => $s->nis,
                    'nama_siswa' => $s->nama_siswa,
                    'nilai_map' => $nilaiMap,
                    'kelengkapan_map' => $kelengkapanMap,
                    'jumlah' => $sum,
                    'rata_rata' => $cnt > 0 ? round($sum / $cnt, 2) : null,
                ];
            }
        }

        return Inertia::render('Admin/RaporLeger', [
            'classes' => $classes,
            'selectedKelasId' => $selectedKelasId,
            'tipe' => $tipe,
            'academicYear' => $setting->academic_year ?? '2026/2027',
            'semester' => $setting->active_semester ?? 'GANJIL',
            'legerSubjects' => $legerSubjects,
            'legerRows' => $legerRows,
        ]);
    }

    /**
     * Halaman Kelengkapan Rapor & Edit Narasi Capaian Kompetensi oleh Admin.
     */
    public function raporKelengkapanIndex(Request $request)
    {
        $classes = Clas::where('is_active', true)
            ->orderBy('nama_kelas')
            ->get(['id_kelas', 'nama_kelas', 'nama_resmi_rapor', 'tingkat', 'jurusan']);

        $selectedKelasId = $request->filled('id_kelas')
            ? (int) $request->input('id_kelas')
            : ($classes->first()?->id_kelas ?? null);

        $periode = strtoupper((string) $request->input('periode', 'STS'));
        if (!in_array($periode, ['STS', 'SAS'], true)) {
            $periode = 'STS';
        }

        $setting = AppSetting::current();
        $academicYear = $setting->academic_year ?? '2026/2027';
        $semester = $setting->active_semester ?? 'GANJIL';

        $kelas = $selectedKelasId ? Clas::with('waliKelas:id_guru,nama_guru')->find($selectedKelasId) : null;
        $studentsData = [];
        $subjectsForEdit = [];

        if ($kelas) {
            $printService = new ReportPrintService();
            $payload = $periode === 'STS'
                ? $printService->buildKhsStsPayload($kelas->id_kelas)
                : $printService->buildRaporAkhirPayload($kelas->id_kelas);

            $notesMap = StudentReportWalasNote::where('academic_year', $academicYear)
                ->where('semester', $semester)
                ->where('periode', $periode)
                ->whereIn('id_siswa', collect($payload['reports'])->pluck('student.id_siswa'))
                ->get()
                ->keyBy('id_siswa');

            foreach ($payload['reports'] as $rep) {
                $sid = (int) $rep['student']['id_siswa'];
                $note = $notesMap->get($sid);
                $abs = $periode === 'STS' ? $rep['kehadiran'] : $rep['ketidakhadiran'];

                $capaianItems = [];
                if ($periode === 'SAS') {
                    foreach (array_merge($rep['umum_rows'] ?? [], $rep['kejuruan_rows'] ?? []) as $r) {
                        $capaianItems[] = [
                            'id_class_subject' => $r['id_class_subject'],
                            'id_mapel' => $r['id_mapel'],
                            'nama_mapel' => $r['nama_mapel'],
                            'nilai_akhir' => $r['nilai_akhir'],
                            'capaian_kompetensi' => $r['capaian_kompetensi'],
                        ];
                    }
                }

                $studentsData[] = [
                    'id_siswa' => $sid,
                    'nama_siswa' => $rep['student']['nama_siswa'],
                    'nis' => $rep['student']['nis'],
                    'peringkat' => $rep['peringkat'],
                    'kelakuan' => $note?->kelakuan ?: 'B',
                    'kerajinan' => $note?->kerajinan ?: 'B',
                    'kerapihan' => $note?->kerapihan ?: 'B',
                    'catatan_walas' => $note?->catatan_walas ?? '',
                    'prestasi_catatan' => $note?->prestasi_catatan ?? '',
                    'ekstrakurikuler' => $note?->ekstrakurikuler ?? [],
                    'sakit_override' => $note?->sakit_override,
                    'izin_override' => $note?->izin_override,
                    'alpa_override' => $note?->alpa_override,
                    'absensi' => $abs,
                    'capaian_items' => $capaianItems,
                ];
            }
        }

        return Inertia::render('WaliKelas/KelengkapanRapor', [
            'isAdmin' => true,
            'classes' => $classes,
            'selectedKelasId' => $selectedKelasId,
            'kelas' => $kelas,
            'periode' => $periode,
            'academicYear' => $academicYear,
            'semester' => $semester,
            'students' => $studentsData,
            'subjects' => $subjectsForEdit,
        ]);
    }

    public function updateWalasNoteByAdmin(Request $request)
    {
        $validated = $request->validate([
            'id_siswa' => 'required|integer|exists:students,id_siswa',
            'periode' => 'required|in:STS,SAS',
            'kelakuan' => 'nullable|in:A,B,C',
            'kerajinan' => 'nullable|in:A,B,C',
            'kerapihan' => 'nullable|in:A,B,C',
            'catatan_walas' => 'nullable|string|max:1000',
            'prestasi_catatan' => 'nullable|string|max:500',
            'ekstrakurikuler' => 'nullable|array|max:10',
            'ekstrakurikuler.*.nama' => 'nullable|string|max:150',
            'ekstrakurikuler.*.keterangan' => 'nullable|string|max:500',
            'sakit_override' => 'nullable|integer|min:0|max:200',
            'izin_override' => 'nullable|integer|min:0|max:200',
            'alpa_override' => 'nullable|integer|min:0|max:200',
        ]);

        $setting = AppSetting::current();
        $cleanEkskul = (new ReportPrintService())->sanitizeEkstrakurikuler($validated['ekstrakurikuler'] ?? []);

        StudentReportWalasNote::updateOrCreate(
            [
                'id_siswa' => (int) $validated['id_siswa'],
                'academic_year' => $setting->academic_year ?? '2026/2027',
                'semester' => $setting->active_semester ?? 'GANJIL',
                'periode' => $validated['periode'],
            ],
            [
                'kelakuan' => $validated['kelakuan'] ?? null,
                'kerajinan' => $validated['kerajinan'] ?? null,
                'kerapihan' => $validated['kerapihan'] ?? null,
                'catatan_walas' => $validated['catatan_walas'] ?? null,
                'prestasi_catatan' => $validated['prestasi_catatan'] ?? null,
                'ekstrakurikuler' => $cleanEkskul,
                'sakit_override' => $validated['sakit_override'] ?? null,
                'izin_override' => $validated['izin_override'] ?? null,
                'alpa_override' => $validated['alpa_override'] ?? null,
                'updated_by' => Auth::id(),
            ]
        );

        return back()->with('success', 'Data kelengkapan rapor siswa berhasil disimpan oleh Admin.');
    }

    public function updateCapaianByAdmin(Request $request)
    {
        $validated = $request->validate([
            'id_siswa' => 'required|integer|exists:students,id_siswa',
            'id_class_subject' => 'required|integer|exists:class_subjects,id_class_subject',
            'deskripsi_capaian' => 'required|string|max:2500',
            'nilai_akhir' => 'nullable|integer|min:0|max:100',
        ]);

        $setting = AppSetting::current();
        $card = ReportCard::firstOrNew([
            'id_siswa' => (int) $validated['id_siswa'],
            'id_class_subject' => (int) $validated['id_class_subject'],
        ]);

        $card->academic_year = $card->academic_year ?: ($setting->academic_year ?? '2026/2027');
        $card->semester = $card->semester ?: ($setting->active_semester ?? 'GANJIL');
        if (array_key_exists('nilai_akhir', $validated) && $validated['nilai_akhir'] !== null) {
            $card->nilai_akhir = (int) $validated['nilai_akhir'];
        }
        $card->deskripsi_capaian = trim($validated['deskripsi_capaian']);
        $card->save();

        return back()->with('success', 'Narasi Capaian Kompetensi Rapor berhasil diperbarui oleh Admin.');
    }

    public function printKhsSts(Request $request)
    {
        $validated = $request->validate([
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
            'id_siswa' => 'nullable|integer|exists:students,id_siswa',
        ]);

        $payload = (new ReportPrintService())->buildKhsStsPayload(
            (int) $validated['id_kelas'],
            !empty($validated['id_siswa']) ? (int) $validated['id_siswa'] : null
        );

        return Inertia::render('Reports/PrintKhsSts', [
            'header' => $payload['header'],
            'reports' => $payload['reports'],
            'backUrl' => '/admin/rapor/kelengkapan?id_kelas=' . (int) $validated['id_kelas'] . '&periode=STS',
        ]);
    }

    public function printRaporAkhir(Request $request)
    {
        $validated = $request->validate([
            'id_kelas' => 'required|integer|exists:classes,id_kelas',
            'id_siswa' => 'nullable|integer|exists:students,id_siswa',
        ]);

        $payload = (new ReportPrintService())->buildRaporAkhirPayload(
            (int) $validated['id_kelas'],
            !empty($validated['id_siswa']) ? (int) $validated['id_siswa'] : null
        );

        return Inertia::render('Reports/PrintRaporAkhir', [
            'header' => $payload['header'],
            'reports' => $payload['reports'],
            'backUrl' => '/admin/rapor/kelengkapan?id_kelas=' . (int) $validated['id_kelas'] . '&periode=SAS',
        ]);
    }
}
