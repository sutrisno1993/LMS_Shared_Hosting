<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class TahunAjaranController extends Controller
{
    public function index()
    {
        $setting = AppSetting::current();

        $stats = [
            'total_siswa'          => DB::table('students')->count(),
            'total_guru'           => DB::table('teachers')->count(),
            'total_kelas'          => DB::table('classes')->count(),
            'total_mapel'          => DB::table('subjects')->count(),
            'total_kbm'            => DB::table('kbm_sessions')->count(),
            'total_absensi'        => DB::table('student_attendances')->count(),
            'total_nilai'          => DB::table('student_grades')->count() + DB::table('student_assessment_scores')->count(),
            'total_rapor'          => DB::table('report_cards')->count(),
            'total_ujian'          => DB::table('live_exams')->count(),
            'total_jawaban'        => DB::table('student_answers')->count(),
            'total_kuesioner'      => DB::table('questionnaire_responses')->count(),
            'total_disiplin'       => DB::table('student_disciplines')->count(),
            'total_materi'         => DB::table('materials')->count(),
            'total_user_non_admin' => DB::table('users')->where('role', '!=', 'ADMIN')->count(),
        ];

        return Inertia::render('Admin/TahunAjaran', [
            'stats' => $stats,
            'currentAcademicYear' => $setting->academic_year,
            'currentSemester' => $setting->active_semester,
            'classes' => \App\Models\Clas::where('is_active', true)->orderBy('nama_kelas')->get(['id_kelas', 'nama_kelas', 'tingkat']),
            'historyCount' => \Illuminate\Support\Facades\Schema::hasTable('student_class_histories')
                ? \App\Models\StudentClassHistory::count()
                : 0,
        ]);
    }

    /**
     * Preview (Dry-Run) Import Kenaikan Kelas & Kelulusan berbasis NIS + Kelas_Status
     */
    public function previewPromotion(Request $request)
    {
        $request->validate([
            'rows' => 'required|array|min:1',
            'rows.*.nis' => 'required',
            'rows.*.kelas_status' => 'required|string|max:100',
        ]);

        $studentsByNis = \App\Models\Student::with('clas:id_kelas,nama_kelas')
            ->get()
            ->keyBy(fn ($s) => trim((string) $s->nis));

        $classesByName = \App\Models\Clas::where('is_active', true)
            ->get()
            ->keyBy(fn ($c) => strtoupper(trim($c->nama_kelas)));

        $summary = [
            'total' => count($request->rows),
            'naik_kelas' => 0,
            'lulus' => 0,
            'tinggal' => 0,
            'error_count' => 0,
        ];
        $previewRows = [];

        foreach ($request->rows as $idx => $row) {
            $nis = trim((string) $row['nis']);
            $targetRaw = trim((string) $row['kelas_status']);
            $targetUpper = strtoupper($targetRaw);

            $student = $studentsByNis->get($nis);
            if (!$student) {
                $summary['error_count']++;
                $previewRows[] = [
                    'row_num' => $idx + 1,
                    'nis' => $nis,
                    'nama_siswa' => '-',
                    'kelas_lama' => '-',
                    'kelas_status' => $targetRaw,
                    'action' => 'ERROR',
                    'error' => "NIS {$nis} tidak ditemukan di siswa aktif.",
                ];
                continue;
            }

            if ($targetUpper === 'LULUS') {
                $summary['lulus']++;
                $previewRows[] = [
                    'row_num' => $idx + 1,
                    'id_siswa' => $student->id_siswa,
                    'nis' => $nis,
                    'nama_siswa' => $student->nama_siswa,
                    'kelas_lama' => $student->clas?->nama_kelas ?? '-',
                    'kelas_status' => 'LULUS',
                    'action' => 'LULUS',
                    'target_kelas_id' => null,
                    'error' => null,
                ];
            } elseif ($targetUpper === 'TINGGAL' || $targetUpper === 'TINGGAL_KELAS') {
                $summary['tinggal']++;
                $previewRows[] = [
                    'row_num' => $idx + 1,
                    'id_siswa' => $student->id_siswa,
                    'nis' => $nis,
                    'nama_siswa' => $student->nama_siswa,
                    'kelas_lama' => $student->clas?->nama_kelas ?? '-',
                    'kelas_status' => 'TINGGAL_KELAS',
                    'action' => 'TINGGAL_KELAS',
                    'target_kelas_id' => $student->id_kelas,
                    'error' => null,
                ];
            } else {
                $targetClass = $classesByName->get($targetUpper);
                if (!$targetClass) {
                    $summary['error_count']++;
                    $previewRows[] = [
                        'row_num' => $idx + 1,
                        'nis' => $nis,
                        'nama_siswa' => $student->nama_siswa,
                        'kelas_lama' => $student->clas?->nama_kelas ?? '-',
                        'kelas_status' => $targetRaw,
                        'action' => 'ERROR',
                        'error' => "Kelas tujuan '{$targetRaw}' tidak ditemukan di Master Kelas.",
                    ];
                    continue;
                }

                $summary['naik_kelas']++;
                $previewRows[] = [
                    'row_num' => $idx + 1,
                    'id_siswa' => $student->id_siswa,
                    'nis' => $nis,
                    'nama_siswa' => $student->nama_siswa,
                    'kelas_lama' => $student->clas?->nama_kelas ?? '-',
                    'kelas_status' => $targetClass->nama_kelas,
                    'action' => 'NAIK_KELAS',
                    'target_kelas_id' => $targetClass->id_kelas,
                    'error' => null,
                ];
            }
        }

        return response()->json([
            'summary' => $summary,
            'rows' => $previewRows,
        ]);
    }

    /**
     * Terapkan Kenaikan Kelas & Kelulusan setelah Preview + Catat Riwayat ke student_class_histories
     */
    public function applyPromotion(Request $request)
    {
        $validated = $request->validate([
            'rows' => 'required|array|min:1',
            'rows.*.nis' => 'required|string',
            'rows.*.kelas_status' => 'required|string|max:100',
            'new_academic_year' => 'nullable|string|max:20',
        ]);

        $setting = AppSetting::current();
        $oldYear = $setting->academic_year ?? '2026/2027';

        $studentsByNis = \App\Models\Student::with('clas:id_kelas,nama_kelas')
            ->get()
            ->keyBy(fn ($s) => trim((string) $s->nis));

        $classesByName = \App\Models\Clas::where('is_active', true)
            ->get()
            ->keyBy(fn ($c) => strtoupper(trim($c->nama_kelas)));

        $counts = ['naik' => 0, 'lulus' => 0, 'tinggal' => 0];

        DB::transaction(function () use ($validated, $studentsByNis, $classesByName, $oldYear, $setting, &$counts) {
            foreach ($validated['rows'] as $row) {
                $nis = trim((string) $row['nis']);
                $targetUpper = strtoupper(trim((string) $row['kelas_status']));
                $student = $studentsByNis->get($nis);
                if (!$student) {
                    continue;
                }

                $oldKelasId = $student->id_kelas;
                $oldKelasNama = $student->clas?->nama_kelas ?? '-';

                if ($targetUpper === 'LULUS') {
                    \App\Models\StudentClassHistory::create([
                        'id_siswa' => $student->id_siswa,
                        'id_kelas' => $oldKelasId,
                        'nama_kelas_snapshot' => $oldKelasNama,
                        'academic_year' => $oldYear,
                        'status' => 'LULUS',
                        'catatan' => "Lulus pada akhir tahun ajaran {$oldYear}",
                        'recorded_by' => auth()->id(),
                    ]);

                    $student->update([
                        'status_siswa' => 'LULUS',
                        'tanggal_keluar' => now()->toDateString(),
                        'alasan_keluar' => "Lulus Tahun Ajaran {$oldYear}",
                        'is_petugas_absen' => false,
                    ]);
                    $counts['lulus']++;
                } elseif ($targetUpper === 'TINGGAL' || $targetUpper === 'TINGGAL_KELAS') {
                    \App\Models\StudentClassHistory::create([
                        'id_siswa' => $student->id_siswa,
                        'id_kelas' => $oldKelasId,
                        'nama_kelas_snapshot' => $oldKelasNama,
                        'academic_year' => $oldYear,
                        'status' => 'TINGGAL_KELAS',
                        'catatan' => "Tinggal kelas di {$oldKelasNama}",
                        'recorded_by' => auth()->id(),
                    ]);
                    $counts['tinggal']++;
                } else {
                    $targetClass = $classesByName->get($targetUpper);
                    if (!$targetClass) {
                        continue;
                    }

                    \App\Models\StudentClassHistory::create([
                        'id_siswa' => $student->id_siswa,
                        'id_kelas' => $oldKelasId,
                        'nama_kelas_snapshot' => $oldKelasNama,
                        'academic_year' => $oldYear,
                        'status' => 'NAIK_KELAS',
                        'catatan' => "Naik dari {$oldKelasNama} ke {$targetClass->nama_kelas}",
                        'recorded_by' => auth()->id(),
                    ]);

                    $student->update([
                        'id_kelas' => $targetClass->id_kelas,
                        'is_petugas_absen' => false,
                    ]);
                    $counts['naik']++;
                }
            }

            if (!empty($validated['new_academic_year'])) {
                $setting->update(['academic_year' => trim($validated['new_academic_year'])]);
            }
        });

        return redirect()->back()->with('success', "Kenaikan kelas & kelulusan berhasil diterapkan: {$counts['naik']} naik kelas, {$counts['lulus']} lulus, {$counts['tinggal']} tinggal kelas. Riwayat kelas lama tersimpan aman.");
    }

    /**
     * Eksekusi proses Ganti Tahun Ajaran.
     * - Mode TRANSITION (default): reset transaksi KBM/nilai/absensi/ujian, pertahankan master Guru, Kelas, Mapel, Kurikulum, Bank Soal & Siswa.
     * - Mode FULL_RESET: hapus seluruh data kecuali jp_schedules, app_settings, curriculum_profiles, dan akun admin.
     */
    public function execute(Request $request)
    {
        $request->validate([
            'password' => 'required|string',
            'mode' => 'nullable|in:TRANSITION,FULL_RESET',
            'new_academic_year' => 'nullable|string|max:30',
            'new_semester' => 'nullable|in:GANJIL,GENAP',
        ]);

        if (!Hash::check($request->password, auth()->user()->password)) {
            return redirect()->back()->with('error', 'Password admin yang dimasukkan salah! Ganti tahun ajaran dibatalkan.');
        }

        $mode = $request->input('mode', 'TRANSITION');

        DB::beginTransaction();

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            // 1. Bersihkan transaksi tahun ajaran berjalan
            DB::table('student_answers')->truncate();
            DB::table('student_attendances')->truncate();
            if (\Illuminate\Support\Facades\Schema::hasTable('student_daily_attendances')) {
                DB::table('student_daily_attendances')->truncate();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('attendance_anomalies')) {
                DB::table('attendance_anomalies')->truncate();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('class_daily_links')) {
                DB::table('class_daily_links')->truncate();
            }
            DB::table('student_assessment_scores')->truncate();
            DB::table('student_grades')->truncate();
            DB::table('student_disciplines')->truncate();
            DB::table('report_cards')->truncate();
            DB::table('questionnaire_responses')->truncate();
            DB::table('teacher_attendances')->truncate();
            DB::table('kbm_sessions')->truncate();
            DB::table('live_exams')->truncate();
            DB::table('events')->truncate();
            DB::table('academic_calendars')->truncate();

            if ($mode === 'FULL_RESET') {
                // Hapus kuesioner, bank soal, kurikulum, materi, jadwal & master
                DB::table('questionnaire_questions')->truncate();
                DB::table('questionnaires')->truncate();
                DB::table('assessment_tp')->truncate();
                DB::table('assessments')->truncate();
                DB::table('rencana_penilaians')->truncate();
                DB::table('questions')->truncate();
                DB::table('question_banks')->truncate();
                DB::table('materials')->truncate();
                DB::table('aktivitas_pembelajarans')->truncate();
                DB::table('sub_materis')->truncate();
                DB::table('bab_tp')->truncate();
                DB::table('babs')->truncate();
                DB::table('learning_topics')->truncate();
                DB::table('learning_objective_class')->truncate();
                DB::table('learning_objectives')->truncate();
                DB::table('atps')->truncate();
                DB::table('learning_elements')->truncate();
                DB::table('timetable')->truncate();
                DB::table('class_subjects')->truncate();
                DB::table('teacher_subjects')->truncate();
                DB::table('student_mutations')->truncate();
                DB::table('students')->truncate();
                DB::table('teachers')->truncate();
                DB::table('personal_access_tokens')->truncate();
                DB::table('password_reset_requests')->truncate();
                DB::table('users')->where('role', '!=', 'ADMIN')->delete();
                DB::table('classes')->truncate();
                DB::table('subjects')->truncate();
            }

            DB::statement('SET FOREIGN_KEY_CHECKS=1');

            // Perbarui tahun ajaran & semester aktif jika diisi
            $setting = AppSetting::current();
            $updates = [];
            if ($request->filled('new_academic_year')) {
                $updates['academic_year'] = $request->new_academic_year;
            }
            if ($request->filled('new_semester')) {
                $updates['active_semester'] = $request->new_semester;
            }
            if (!empty($updates)) {
                $setting->update($updates);
            }

            DB::commit();

            $msg = $mode === 'TRANSITION'
                ? 'Transisi tahun ajaran berhasil! Data transaksi dibersihkan, sedangkan Data Master (Guru, Kelas, Mapel, Siswa, Kurikulum & Bank Soal) tetap dipertahankan.'
                : 'Reset total tahun ajaran berhasil! Anda dapat mengisi data master baru melalui menu Admin.';

            return redirect()->back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            DB::statement('SET FOREIGN_KEY_CHECKS=1');

            return redirect()->back()->with('error', 'Gagal memproses tahun ajaran: ' . $e->getMessage());
        }
    }
}
