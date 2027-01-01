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
use App\Models\Material;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeacherNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

    public function test_auto_copy_materi_and_tugas_copies_only_to_same_grade_sibling_classes(): void
    {
        Storage::fake('public');

        $guru = Teacher::create(['nama_guru' => 'Pak Paralel', 'is_active' => true]);
        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'guru_paralel_' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
            'password_changed_at' => now(),
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Matematika Paralel ' . uniqid(),
            'kategori_mapel' => 'Umum',
            'kkm' => 75,
            'is_active' => true,
        ]);

        $kelasX1 = Clas::create(['nama_kelas' => 'X PAR 1 ' . uniqid(), 'tingkat' => 'X', 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $kelasX2 = Clas::create(['nama_kelas' => 'X PAR 2 ' . uniqid(), 'tingkat' => 'X', 'shift_operasional' => 'SIANG', 'is_active' => true]);
        $kelasXI1 = Clas::create(['nama_kelas' => 'XI PAR 1 ' . uniqid(), 'tingkat' => 'XI', 'shift_operasional' => 'PAGI', 'is_active' => true]);

        foreach ([$kelasX1, $kelasX2, $kelasXI1] as $cls) {
            ClassSubject::create([
                'id_kelas' => $cls->id_kelas,
                'id_mapel' => $mapel->id_mapel,
                'durasi_jp' => 2,
                'id_guru_mutlak' => $guru->id_guru,
            ]);
        }

        // 1. Upload Materi di /guru/materi untuk kelas X1 -> harus auto copy ke X2, TIDAK ke XI1
        $this->actingAs($userGuru)
            ->post('/guru/materi', [
                'judul' => 'Modul Persamaan Linear',
                'deskripsi' => 'Bab 1',
                'id_kelas' => $kelasX1->id_kelas,
                'id_mapel' => $mapel->id_mapel,
                'file' => UploadedFile::fake()->create('modul_linear.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $matX1 = Material::where('id_mapel', $mapel->id_mapel)->where('id_kelas', $kelasX1->id_kelas)->first();
        $matX2 = Material::where('id_mapel', $mapel->id_mapel)->where('id_kelas', $kelasX2->id_kelas)->first();
        $matXI1 = Material::where('id_mapel', $mapel->id_mapel)->where('id_kelas', $kelasXI1->id_kelas)->first();

        $this->assertNotNull($matX1);
        $this->assertNotNull($matX2);
        $this->assertNull($matXI1);
        $this->assertSame($matX1->file_path, $matX2->file_path);

        // Hapus salinan di X1 tidak boleh menghapus file fisik selama X2 masih memakai path yang sama
        $this->actingAs($userGuru)->delete('/guru/materi/' . $matX1->id_materi)->assertRedirect();
        Storage::disk('public')->assertExists($matX2->file_path);

        // 2. Buat Tugas di sesi KBM X1 -> harus auto copy ke X2, TIDAK ke XI1
        $cp = CurriculumCp::create([
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-PAR-1',
            'judul_cp' => 'Aljabar',
            'deskripsi_cp' => 'Capaian Aljabar',
            'urutan' => 1,
        ]);

        $tp = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'kode_tp' => 'TP-PAR-1',
            'deskripsi_tp' => 'Menyelesaikan SPLDV',
            'urutan' => 1,
        ]);

        $session = KbmSession::create([
            'tanggal' => now()->toDateString(),
            'jam_ke' => 1,
            'id_kelas' => $kelasX1->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'id_guru_terjadwal' => $guru->id_guru,
            'id_guru_aktual' => $guru->id_guru,
            'status_sesi' => 'AKTIF',
            'status_guru' => 'HADIR',
            'jumlah_jp' => 2,
            'waktu_scan_masuk' => now(),
        ]);

        $this->actingAs($userGuru)
            ->post("/guru/sesi-kbm/{$session->id}/buat-tugas-tp", [
                'id_tp' => $tp->id_tp,
                'judul' => 'Latihan SPLDV Bab 1',
                'fungsi_asesmen' => 'SUMATIF',
                'jenis_kegiatan' => 'TUGAS',
                'bentuk_bukti' => 'UPLOAD_FILE',
                'deadline_mode' => 'HARI_INI',
                'auto_copy_same_grade' => true,
            ])
            ->assertRedirect();

        $this->assertEquals(1, Assignment::where('id_mapel', $mapel->id_mapel)->where('id_kelas', $kelasX1->id_kelas)->where('judul', 'Latihan SPLDV Bab 1')->count());
        $this->assertEquals(1, Assignment::where('id_mapel', $mapel->id_mapel)->where('id_kelas', $kelasX2->id_kelas)->where('judul', 'Latihan SPLDV Bab 1')->count());
        $this->assertEquals(0, Assignment::where('id_mapel', $mapel->id_mapel)->where('id_kelas', $kelasXI1->id_kelas)->where('judul', 'Latihan SPLDV Bab 1')->count());
    }

    public function test_nilai_akhir_filters_kelas_list_strictly_by_selected_mapel_allocation(): void
    {
        $guru = Teacher::create(['nama_guru' => 'Pak Multi Mapel', 'is_active' => true]);
        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'guru_na_' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
            'password_changed_at' => now(),
        ]);

        $kelasOtkp = Clas::create(['nama_kelas' => 'X OTKP 1', 'tingkat' => 'X', 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $kelasTjkt = Clas::create(['nama_kelas' => 'X TJKT 1', 'tingkat' => 'X', 'shift_operasional' => 'PAGI', 'is_active' => true]);

        $mapelInfo = Subject::create(['nama_mapel' => 'Informatika', 'kategori_mapel' => 'Umum', 'kkm' => 75, 'is_active' => true]);
        $mapelTjkt = Subject::create(['nama_mapel' => 'Dasar-Dasar TJKT', 'kategori_mapel' => 'Kejuruan', 'kkm' => 80, 'is_active' => true]);

        ClassSubject::create([
            'id_kelas' => $kelasOtkp->id_kelas,
            'id_mapel' => $mapelInfo->id_mapel,
            'durasi_jp' => 2,
            'id_guru_mutlak' => $guru->id_guru,
        ]);

        ClassSubject::create([
            'id_kelas' => $kelasTjkt->id_kelas,
            'id_mapel' => $mapelTjkt->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru->id_guru,
        ]);

        // Ketika guru memilih mapel TJKT namun parameter kelas masih X OTKP 1, backend harus memfilter ke X TJKT 1 saja
        $this->actingAs($userGuru)
            ->get("/guru/nilai-akhir?id_mapel={$mapelTjkt->id_mapel}&id_kelas={$kelasOtkp->id_kelas}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Guru/NilaiAkhir')
                ->where('selectedMapel', $mapelTjkt->id_mapel)
                ->where('selectedKelas', $kelasTjkt->id_kelas)
                ->has('kelasList', 1)
                ->where('kelasList.0.id_kelas', $kelasTjkt->id_kelas)
            );
    }
}
