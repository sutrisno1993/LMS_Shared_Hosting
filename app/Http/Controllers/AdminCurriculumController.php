<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\CurriculumProfile;
use App\Models\DataSyncLog;
use App\Services\SitabSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class AdminCurriculumController extends Controller
{
    /**
     * Halaman Pengaturan Kurikulum, Identitas Sekolah & Integrasi SITAB
     */
    public function index()
    {
        $setting = AppSetting::current();
        $profiles = CurriculumProfile::orderBy('id')->get();

        $effectiveKey = config('services.sitab.key') ?: $setting->sitab_api_key;
        $syncLogs = Schema::hasTable('data_sync_logs')
            ? DataSyncLog::orderByDesc('created_at')->orderByDesc('id')->limit(50)->get()
            : collect();

        return Inertia::render('Admin/KurikulumSetting', [
            'setting' => $setting,
            'profiles' => $profiles,
            'sitabTokenConfigured' => !empty($effectiveKey),
            'sitabTokenFromEnv' => !empty(config('services.sitab.key')),
            'sitabApiKey' => $setting->sitab_api_key ?? '',
            'syncEndpoint' => url('/api/v1/sync-all'),
            'syncLogs' => $syncLogs,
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
        if (empty($validated['operation_mode'])) {
            $validated['operation_mode'] = $setting->operation_mode ?? 'PRO';
        }
        $setting->update($validated);

        return redirect()->back()->with('success', 'Pengaturan sekolah, tahun ajaran, dan opsi master berhasil disimpan!');
    }

    /**
     * Ganti Mode Operasional Cepat (Mode Sederhana vs Mode Pro / Expert)
     */
    public function updateOperationMode(Request $request)
    {
        $validated = $request->validate([
            'operation_mode' => 'required|in:SIMPLE,PRO',
            'require_student_qr_validation' => 'nullable|boolean',
        ]);

        $setting = AppSetting::current();
        $updates = ['operation_mode' => $validated['operation_mode']];
        if (array_key_exists('require_student_qr_validation', $validated)) {
            $updates['require_student_qr_validation'] = (bool) $validated['require_student_qr_validation'];
        }
        $setting->update($updates);

        $label = $validated['operation_mode'] === 'SIMPLE' ? 'Mode Sederhana (Fleksibel)' : 'Mode Pro / Expert (Terjadwal)';
        return redirect()->back()->with('success', "Mode operasional sistem berhasil diubah ke {$label}!");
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

            $cs->update(['id_guru_mutlak' => $newGuruId]);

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
}
