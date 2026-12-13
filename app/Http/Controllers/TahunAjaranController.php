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
        ]);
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
