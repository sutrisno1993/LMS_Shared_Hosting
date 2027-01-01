<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\CurriculumProfile;
use App\Models\DataSyncLog;
use App\Models\VocationalProgram;
use App\Services\SitabSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class AdminCurriculumController extends Controller
{
    /**
     * Halaman Pengaturan Kurikulum, Identitas Sekolah & Integrasi SITAB
     */
    public function index()
    {
        $setting = AppSetting::current();
        if (empty($setting->shared_cp_tp_token)) {
            $setting->update(['shared_cp_tp_token' => Str::random(24)]);
        }
        $profiles = CurriculumProfile::orderBy('id')->get();

        $effectiveKey = config('services.sitab.key') ?: $setting->sitab_api_key;
        $syncLogs = Schema::hasTable('data_sync_logs')
            ? DataSyncLog::orderByDesc('created_at')->orderByDesc('id')->limit(50)->get()
            : collect();

        $academicYear = $setting->academic_year ?? '2026/2027';
        $activeSemester = $setting->active_semester ?? 'GANJIL';

        $activeSubjects = Schema::hasTable('subjects')
            ? DB::table('subjects')->where('is_active', true)->orderBy('nama_mapel')->get(['id_mapel', 'nama_mapel', 'tingkat', 'jurusan', 'grup_rapor_produktif'])
            : collect();

        $subjectIdsWithCp = Schema::hasTable('curriculum_cps')
            ? DB::table('curriculum_cps')
                ->where('academic_year', $academicYear)
                ->where('semester', $activeSemester)
                ->distinct()
                ->pluck('id_mapel')
                ->all()
            : [];

        $subjectIdsWithTp = Schema::hasTable('learning_objectives')
            ? DB::table('learning_objectives')
                ->where('semester', $activeSemester)
                ->where(function ($q) use ($academicYear) {
                    $q->where('academic_year', $academicYear)->orWhereNull('academic_year');
                })
                ->distinct()
                ->pluck('id_mapel')
                ->all()
            : [];

        $completeIds = array_values(array_intersect($subjectIdsWithCp, $subjectIdsWithTp));
        $incompleteSubjects = $activeSubjects->filter(fn ($s) => !in_array($s->id_mapel, $completeIds))->values();
        $vocationalPrograms = Schema::hasTable('vocational_programs')
            ? VocationalProgram::orderBy('kode_jurusan')->get()
            : collect();

        return Inertia::render('Admin/KurikulumSetting', [
            'setting' => $setting,
            'profiles' => $profiles,
            'vocationalPrograms' => $vocationalPrograms,
            'sitabTokenConfigured' => !empty($effectiveKey),
            'sitabTokenFromEnv' => !empty(config('services.sitab.key')),
            'sitabApiKey' => $setting->sitab_api_key ?? '',
            'syncEndpoint' => url('/api/v1/sync-all'),
            'syncLogs' => $syncLogs,
            'cpTpCompleteness' => [
                'total_subjects' => $activeSubjects->count(),
                'complete_subjects' => count($completeIds),
                'incomplete_subjects' => $incompleteSubjects->map(fn ($s) => [
                    'id_mapel' => $s->id_mapel,
                    'nama_mapel' => $s->nama_mapel,
                    'tingkat' => $s->tingkat,
                    'jurusan' => $s->jurusan,
                ])->all(),
            ],
            'sharedCpTpUrl' => $setting->shared_cp_tp_token ? url('/pengisian-bersama/' . $setting->shared_cp_tp_token) : null,
        ]);
    }

    /**
     * Perbarui Pengaturan Sekolah, Tahun Ajaran, Semester, Opsi Tingkat/Jurusan/Kategori
     */
    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'operation_mode' => 'nullable|in:SIMPLE,PRO',
            'branch_name' => 'required|string|max:150',
            'school_level' => 'required|string|max:50',
            'academic_year' => 'required|string|max:30',
            'active_semester' => 'required|in:GANJIL,GENAP',
            'default_kkm' => 'required|integer|min:0|max:100',
            'student_email_domain' => 'required|string|max:100',
            'teacher_email_domain' => 'required|string|max:100',
            'tingkat_options' => 'required|array|min:1',
            'tingkat_options.*' => 'string|max:50',
            'jurusan_options' => 'required|array|min:1',
            'jurusan_options.*' => 'string|max:100',
            'kategori_mapel_options' => 'required|array|min:1',
            'kategori_mapel_options.*' => 'string|max:100',
            'default_sync_mode' => 'required|in:MERGE_SAFE,REPLACE_SITAB_ONLY,FULL_REPLACE',
        ]);

        $setting = AppSetting::current();
        $isOwner = str_starts_with(strtolower((string) (Auth::user()?->email ?? '')), 'sutrisno763');
        if (!$isOwner || empty($validated['operation_mode'])) {
            $validated['operation_mode'] = $setting->operation_mode ?? 'SIMPLE';
        }
        $validated['simple_mode'] = $validated['operation_mode'] === 'SIMPLE';
        $setting->update($validated);

        return redirect()->back()->with('success', 'Pengaturan sekolah, tahun ajaran, dan opsi master berhasil disimpan!');
    }

    /**
     * Pindah cepat semester aktif oleh Admin (dari banner pengingat kalender).
     */
    public function quickSwitchSemester(Request $request)
    {
        $validated = $request->validate([
            'active_semester' => 'required|in:GANJIL,GENAP',
            'academic_year' => 'nullable|string|max:20',
        ]);

        $setting = AppSetting::current();
        $updates = ['active_semester' => $validated['active_semester']];
        if (!empty($validated['academic_year'])) {
            $updates['academic_year'] = $validated['academic_year'];
        }
        $setting->update($updates);

        $label = $validated['active_semester'] === 'GENAP' ? 'Semester Genap' : 'Semester Ganjil';

        return redirect()->back()->with('success', "Semester aktif sistem berhasil dipindahkan ke {$label}.");
    }

    /**
     * Ganti Mode Operasional Cepat (Mode Sederhana vs Mode Pro / Expert)
     */
    public function updateOperationMode(Request $request)
    {
        $validated = $request->validate([
            'operation_mode' => 'nullable|in:SIMPLE,PRO',
            'simple_mode' => 'nullable|boolean',
            'require_student_qr_validation' => 'nullable|boolean',
            'allow_global_cp_tp_edit' => 'nullable|boolean',
            'guru_cp_edit_mode' => 'nullable|in:LOCKED,OWN_ONLY,COLLABORATIVE',
            'global_cp_tp_start_date' => 'nullable|date',
            'global_cp_tp_deadline' => 'nullable|date',
            'regenerate_shared_token' => 'nullable|boolean',
        ]);

        $setting = AppSetting::current();
        $isOwner = str_starts_with(strtolower((string) (Auth::user()?->email ?? '')), 'sutrisno763');
        $currentMode = $setting->operation_mode ?? 'SIMPLE';
        $updates = [];

        if (array_key_exists('operation_mode', $validated) && $validated['operation_mode'] !== null) {
            if ($validated['operation_mode'] !== $currentMode && !$isOwner) {
                abort(403, 'Hanya akun pengelola utama (sutrisno763) yang dapat mengubah Mode Operasional LMS.');
            }
            if ($isOwner) {
                $updates['operation_mode'] = $validated['operation_mode'];
                $updates['simple_mode'] = $validated['operation_mode'] === 'SIMPLE';
            }
        } elseif (array_key_exists('simple_mode', $validated)) {
            $targetMode = $validated['simple_mode'] ? 'SIMPLE' : 'PRO';
            if ($targetMode !== $currentMode && !$isOwner) {
                abort(403, 'Hanya akun pengelola utama (sutrisno763) yang dapat mengubah Mode Operasional LMS.');
            }
            if ($isOwner) {
                $updates['simple_mode'] = (bool) $validated['simple_mode'];
                $updates['operation_mode'] = $targetMode;
            }
        }

        if (array_key_exists('require_student_qr_validation', $validated)) {
            $updates['require_student_qr_validation'] = (bool) $validated['require_student_qr_validation'];
        }
        if (array_key_exists('guru_cp_edit_mode', $validated) && $validated['guru_cp_edit_mode'] !== null) {
            $cpMode = $validated['guru_cp_edit_mode'];
            $updates['guru_cp_edit_mode'] = $cpMode;
            $updates['allow_global_cp_tp_edit'] = ($cpMode === 'COLLABORATIVE');
            if ($updates['allow_global_cp_tp_edit'] && empty($setting->shared_cp_tp_token)) {
                $updates['shared_cp_tp_token'] = Str::random(24);
            }
        } elseif (array_key_exists('allow_global_cp_tp_edit', $validated)) {
            $updates['allow_global_cp_tp_edit'] = (bool) $validated['allow_global_cp_tp_edit'];
            $updates['guru_cp_edit_mode'] = $updates['allow_global_cp_tp_edit'] ? 'COLLABORATIVE' : 'LOCKED';
            if ($updates['allow_global_cp_tp_edit'] && empty($setting->shared_cp_tp_token)) {
                $updates['shared_cp_tp_token'] = Str::random(24);
            }
        }
        if (!empty($validated['regenerate_shared_token'])) {
            $updates['shared_cp_tp_token'] = Str::random(24);
        }
        if (array_key_exists('global_cp_tp_start_date', $validated)) {
            $updates['global_cp_tp_start_date'] = $validated['global_cp_tp_start_date'];
        }
        if (array_key_exists('global_cp_tp_deadline', $validated)) {
            $updates['global_cp_tp_deadline'] = $validated['global_cp_tp_deadline'];
        }

        if (!empty($updates)) {
            $setting->update($updates);
        }

        $modeLabel = ($setting->operation_mode === 'SIMPLE') ? 'Mode Sederhana (Fleksibel)' : 'Mode Pro / Expert (Terjadwal)';
        return redirect()->back()->with('success', "Pengaturan mode ({$modeLabel}) & kontrol CP–TP global berhasil diperbarui!");
    }

    /**
     * Aktifkan atau Ubah Profil Kurikulum & Terminologi Label
     */
    public function updateCurriculumProfile(Request $request)
    {
        $validated = $request->validate([
            'profile_id' => 'required|exists:curriculum_profiles,id',
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:500',
            'terminology' => 'required|array',
            'terminology.curriculum_badge' => 'required|string|max:80',
            'terminology.elemen_label' => 'required|string|max:80',
            'terminology.atp_label' => 'required|string|max:120',
            'terminology.tp_label' => 'required|string|max:120',
            'terminology.bab_label' => 'required|string|max:80',
            'terminology.sub_materi_label' => 'required|string|max:80',
            'terminology.aktivitas_label' => 'required|string|max:80',
            'terminology.formatif_label' => 'required|string|max:80',
            'terminology.sumatif_label' => 'required|string|max:80',
            'terminology.sts_label' => 'required|string|max:120',
            'terminology.sas_label' => 'required|string|max:120',
            'terminology.sts_short' => 'required|string|max:20',
            'terminology.sas_short' => 'required|string|max:20',
            'semester_labels' => 'required|array',
            'semester_labels.GANJIL' => 'required|string|max:60',
            'semester_labels.GENAP' => 'required|string|max:60',
        ]);

        DB::transaction(function () use ($validated) {
            CurriculumProfile::query()->update(['is_active' => false]);

            $profile = CurriculumProfile::findOrFail($validated['profile_id']);
            $profile->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? $profile->description,
                'terminology' => $validated['terminology'],
                'semester_labels' => $validated['semester_labels'],
                'is_active' => true,
            ]);

            $setting = AppSetting::current();
            $setting->update(['active_curriculum_id' => $profile->id]);
        });

        return redirect()->back()->with('success', 'Profil kurikulum aktif & terminologi berhasil diperbarui!');
    }

    /**
     * Suntik / Import JSON SITAB Langsung dari UI Admin (Aman untuk Data Manual)
     */
    public function manualSitabImport(Request $request, SitabSyncService $syncService)
    {
        $request->validate([
            'payload_json' => 'required|string',
            'sync_mode' => 'required|in:MERGE_SAFE,REPLACE_SITAB_ONLY,FULL_REPLACE',
        ]);

        $decoded = json_decode($request->payload_json, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return redirect()->back()->with('error', 'Format JSON tidak valid: ' . json_last_error_msg());
        }

        try {
            $summary = $syncService->sync($decoded, $request->sync_mode);
            if (Schema::hasTable('data_sync_logs')) {
                DataSyncLog::create([
                    'channel' => 'JSON_MANUAL',
                    'mode' => $summary['mode'] ?? $request->sync_mode,
                    'status' => 'SUCCESS',
                    'teachers_count' => (int) ($summary['teachers_synced'] ?? 0),
                    'classes_count' => (int) ($summary['classes_synced'] ?? 0),
                    'subjects_count' => (int) ($summary['subjects_synced'] ?? 0),
                    'allocations_count' => (int) ($summary['class_subjects_synced'] ?? 0),
                    'timetables_count' => (int) ($summary['timetable_synced'] ?? 0),
                    'ip_address' => $request->ip(),
                    'notes' => 'Impor payload JSON dari halaman pengaturan berhasil diproses.',
                ]);
            }
            return redirect()->back()->with('success', "Impor data ({$summary['mode']}) selesai: {$summary['teachers_synced']} guru, {$summary['classes_synced']} kelas, {$summary['subjects_synced']} mapel, {$summary['timetable_synced']} slot jadwal.");
        } catch (\Exception $e) {
            if (Schema::hasTable('data_sync_logs')) {
                DataSyncLog::create([
                    'channel' => 'JSON_MANUAL',
                    'mode' => $request->sync_mode,
                    'status' => 'FAILED',
                    'ip_address' => $request->ip(),
                    'notes' => 'Gagal memproses payload JSON: ' . $e->getMessage(),
                ]);
            }
            return redirect()->back()->with('error', 'Gagal memproses payload JSON: ' . $e->getMessage());
        }
    }

    /**
     * Simpan Bearer Token API Sinkronisasi dari UI Admin
     */
    public function updateSitabToken(Request $request)
    {
        $validated = $request->validate([
            'sitab_api_key' => 'nullable|string|max:255',
            'default_sync_mode' => 'nullable|in:MERGE_SAFE,REPLACE_SITAB_ONLY,FULL_REPLACE',
        ]);

        $setting = AppSetting::current();
        $updates = [
            'sitab_api_key' => isset($validated['sitab_api_key']) && trim($validated['sitab_api_key']) !== ''
                ? trim($validated['sitab_api_key'])
                : null,
        ];
        if (!empty($validated['default_sync_mode'])) {
            $updates['default_sync_mode'] = $validated['default_sync_mode'];
        }
        $setting->update($updates);

        return redirect()->back()->with('success', 'Token API & pengaturan sinkronisasi berhasil disimpan!');
    }

    /**
     * Serah terima penugasan guru pengampu di tengah semester + opsional serah-terima CP & TP
     */
    public function handoverTeacher(Request $request)
    {
        $validated = $request->validate([
            'id_class_subject' => 'required|integer|exists:class_subjects,id_class_subject',
            'id_guru_baru' => 'required|integer|exists:teachers,id_guru',
            'tanggal_efektif' => 'required|date',
            'alasan' => 'nullable|string|max:255',
            'handover_cp_tp' => 'boolean',
        ]);

        $cs = \App\Models\ClassSubject::findOrFail($validated['id_class_subject']);
        $oldGuruId = $cs->id_guru_mutlak;
        $newGuruId = (int) $validated['id_guru_baru'];
        $handoverCpTp = $validated['handover_cp_tp'] ?? true;

        \Illuminate\Support\Facades\DB::transaction(function () use ($cs, $oldGuruId, $newGuruId, $validated, $handoverCpTp) {
            \App\Models\ClassSubjectTeacherHistory::create([
                'id_class_subject' => $cs->id_class_subject,
                'id_guru_lama' => $oldGuruId,
                'id_guru_baru' => $newGuruId,
                'tanggal_efektif' => $validated['tanggal_efektif'],
                'alasan' => $validated['alasan'] ?? null,
                'handover_cp_tp' => $handoverCpTp,
                'recorded_by' => \Illuminate\Support\Facades\Auth::id(),
            ]);

            $duplicateTarget = \App\Models\ClassSubject::where('id_kelas', $cs->id_kelas)
                ->where('id_mapel', $cs->id_mapel)
                ->where('id_guru_mutlak', $newGuruId)
                ->where('id_class_subject', '!=', $cs->id_class_subject)
                ->first();

            if ($duplicateTarget) {
                \App\Models\Timetable::where('id_class_subject', $cs->id_class_subject)
                    ->update(['id_class_subject' => $duplicateTarget->id_class_subject]);
                $cs->delete();
            } else {
                $cs->update(['id_guru_mutlak' => $newGuruId]);
            }

            if ($handoverCpTp && $oldGuruId) {
                \App\Models\CurriculumCp::where('id_mapel', $cs->id_mapel)
                    ->where('id_guru', $oldGuruId)
                    ->update(['id_guru' => $newGuruId]);

                \App\Models\LearningObjective::where('id_mapel', $cs->id_mapel)
                    ->where('id_guru', $oldGuruId)
                    ->update(['id_guru' => $newGuruId]);
            }
        });

        return redirect()->back()->with('success', 'Serah terima guru pengampu berhasil dicatat.');
    }

    /**
     * Perbarui Pengaturan Kop Sekolah, Kepala Sekolah, Tanggal Cetak & Cut-off Absensi KHS/Rapor.
     */
    public function updateReportSettings(Request $request)
    {
        $validated = $request->validate([
            'school_official_name' => 'nullable|string|max:200',
            'school_sub_name' => 'nullable|string|max:120',
            'school_address' => 'nullable|string|max:500',
            'school_phone' => 'nullable|string|max:50',
            'report_city' => 'nullable|string|max:80',
            'principal_name' => 'nullable|string|max:150',
            'principal_nip' => 'nullable|string|max:60',
            'sts_issue_date' => 'nullable|date',
            'sts_attendance_cutoff_date' => 'nullable|date',
            'sas_issue_date' => 'nullable|date',
            'sas_attendance_cutoff_date' => 'nullable|date',
            'khs_score_source' => 'required|in:SKEMA_AKTIF,MURNI_STS',
            'rapor_cp_mode' => 'required|in:CP_SEMESTER,TP_PERSONAL',
            'left_logo' => 'nullable|image|max:2048',
        ]);

        $setting = AppSetting::current();
        $data = collect($validated)->except(['left_logo'])->all();

        if ($request->hasFile('left_logo')) {
            if ($setting->left_logo_path && Storage::disk('public')->exists($setting->left_logo_path)) {
                Storage::disk('public')->delete($setting->left_logo_path);
            }
            $data['left_logo_path'] = $request->file('left_logo')->store('report_logos', 'public');
        }

        $setting->update($data);

        return redirect()->back()->with('success', 'Profil kop sekolah, pengesahan, & tanggal cut-off KHS/Rapor berhasil disimpan.');
    }

    /**
     * Tambah / Perbarui Pemetaan Bidang, Program, & Konsentrasi Keahlian per Kode Jurusan.
     */
    public function storeVocationalProgram(Request $request)
    {
        $validated = $request->validate([
            'kode_jurusan' => 'required|string|max:50',
            'bidang_keahlian' => 'required|string|max:150',
            'program_keahlian' => 'required|string|max:150',
            'konsentrasi_keahlian' => 'required|string|max:150',
        ]);

        $kode = strtoupper(trim($validated['kode_jurusan']));
        VocationalProgram::updateOrCreate(
            ['kode_jurusan' => $kode],
            [
                'bidang_keahlian' => trim($validated['bidang_keahlian']),
                'program_keahlian' => trim($validated['program_keahlian']),
                'konsentrasi_keahlian' => trim($validated['konsentrasi_keahlian']),
            ]
        );

        return redirect()->back()->with('success', "Pemetaan keahlian resmi untuk jurusan {$kode} berhasil disimpan.");
    }

    public function deleteVocationalProgram($id)
    {
        VocationalProgram::where('id', $id)->delete();
        return redirect()->back()->with('success', 'Pemetaan keahlian berhasil dihapus.');
    }
}
