<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CpMaterial;
use App\Models\CurriculumCp;
use App\Models\KbmSession;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeacherNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GuruUxAndNotificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_teacher_urgent_notifications_include_active_session_ungraded_task_and_missing_tp_material(): void
    {
        AppSetting::current()->update([
            'operation_mode' => 'SIMPLE',
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
        ]);

        $guru = Teacher::create([
            'nama_guru' => 'Pak Uji UX',
            'no_wa' => '081234567890',
            'is_active' => true,
        ]);

        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'guru_ux_' . uniqid() . '@test.local',
            'password' => Hash::make('081234567890'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
            'password_changed_at' => null,
        ]);

        $kelas = Clas::create([
            'nama_kelas' => 'X UX ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'is_active' => true,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Informatika UX ' . uniqid(),
            'kategori_mapel' => 'Umum',
            'kkm' => 75,
            'is_active' => true,
        ]);

        ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 2,
            'id_guru_mutlak' => $guru->id_guru,
        ]);

        $siswa = Student::create([
            'nis' => 'UX' . rand(1000, 9999),
            'nama_siswa' => 'Siswa UX',
            'id_kelas' => $kelas->id_kelas,
        ]);

        $cp = CurriculumCp::create([
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-UX-1',
            'judul_cp' => 'Pemrograman Dasar',
            'deskripsi_cp' => 'Peserta didik mampu memahami konsep algoritma dan pemrograman dasar.',
            'urutan' => 1,
        ]);

        $tp = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'kode_tp' => 'TP-UX-1',
            'deskripsi_tp' => 'Algoritma Sederhana',
            'urutan' => 1,
        ]);

        $session = KbmSession::create([
            'tanggal' => now()->toDateString(),
            'jam_ke' => 1,
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'id_guru_terjadwal' => $guru->id_guru,
            'id_guru_aktual' => $guru->id_guru,
            'status_sesi' => 'AKTIF',
            'status_guru' => 'HADIR',
            'jumlah_jp' => 2,
            'waktu_scan_masuk' => now(),
        ]);

        $assignment = Assignment::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'id_tp' => $tp->id_tp,
            'id_kbm_session' => $session->id,
            'judul' => 'Latihan Flowchart',
            'status' => 'AKTIF',
        ]);

        AssignmentSubmission::create([
            'id_tugas' => $assignment->id_tugas,
            'id_siswa' => $siswa->id_siswa,
            'file_path' => 'submissions/test_flowchart.pdf',
            'file_name' => 'test_flowchart.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 1024,
            'status' => 'TERKIRIM',
            'first_submitted_at' => now(),
        ]);

        // Dashboard loads cleanly with beginner UX props & shared notifications
        $this->actingAs($userGuru)
            ->get('/guru/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Guru/Dashboard')
                ->where('auth.user.must_change_password', true)
                ->has('ungradedTasks', 1)
                ->has('missingTpMaterialsSummary', 1)
                ->where('missingTpMaterialsSummary.0.missing_count', 1)
                ->has('auth.notifications', 3)
                ->where('auth.notifications.0.type', 'session_active')
                ->where('auth.notifications.1.type', 'ungraded_task')
                ->where('auth.notifications.2.type', 'tp_missing_material')
            );

        // Once material is linked to TP, tp_missing_material notification clears
        $material = CpMaterial::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $guru->id_guru,
            'judul_materi' => 'Slide Algoritma',
            'tautan_url' => 'https://example.com/algoritma',
            'urutan' => 1,
        ]);
        $tp->cpMaterials()->attach($material->id_cp_material);

        $notificationsAfter = app(TeacherNotificationService::class)->getNotificationsForTeacher($guru->id_guru);
        $typesAfter = array_column($notificationsAfter, 'type');
        $this->assertNotContains('tp_missing_material', $typesAfter);
        $this->assertContains('ungraded_task', $typesAfter);
    }

    public function test_default_password_banner_flag_clears_permanently_after_teacher_changes_password(): void
    {
        $guru = Teacher::create([
            'nama_guru' => 'Bu Uji Password',
            'no_wa' => '089988776655',
            'is_active' => true,
        ]);

        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'guru_pw_' . uniqid() . '@test.local',
            'password' => Hash::make('089988776655'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
            'password_changed_at' => null,
        ]);

        $this->actingAs($userGuru)
            ->get('/guru/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.must_change_password', true)
            );

        $this->actingAs($userGuru)
            ->post('/guru/ganti-password', [
                'new_password' => 'amansekali2027',
                'new_password_confirmation' => 'amansekali2027',
            ])
            ->assertRedirect();

        $this->assertNotNull($userGuru->fresh()->password_changed_at);

        $this->actingAs($userGuru->fresh())
            ->get('/guru/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.must_change_password', false)
            );
    }

    public function test_previously_changed_password_with_null_timestamp_auto_clears_banner(): void
    {
        $guru = Teacher::create([
            'nama_guru' => 'Pak Sudah Ganti Sebelum Update',
            'no_wa' => '081122334455',
            'is_active' => true,
        ]);

        // Password sudah bukan no_wa, tapi password_changed_at masih null karena bug $fillable lama
        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'guru_backfill_' . uniqid() . '@test.local',
            'password' => Hash::make('passwordSudahBaru99'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
            'password_changed_at' => null,
        ]);

        $this->actingAs($userGuru)
            ->get('/guru/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.must_change_password', false)
            );

        $this->assertNotNull($userGuru->fresh()->password_changed_at);
    }

    public function test_admin_giapapp_big_progress_dashboard_and_admin_summary_work(): void
    {
        $admin = User::create([
            'name' => 'Admin Giap Test',
            'email' => 'admin_giap_' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'ADMIN',
        ]);

        $this->actingAs($admin)
            ->get('/admin/perkembangan-giapapp')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Monitoring/PerkembanganGiapApp')
                ->where('mode', 'admin')
                ->has('categoryBreakdown', 5)
                ->has('shiftBreakdown', 2)
                ->has('dailyActivity', 14)
                ->has('highlights')
            );

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->has('giapSummary.total_siswa')
                ->has('giapSummary.total_sesi')
            );
    }
}
