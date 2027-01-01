<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CpClassTeacher;
use App\Models\CpMaterial;
use App\Models\CurriculumCp;
use App\Models\KbmSession;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TpAssessmentSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class TeacherTpProgressionAndEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private function createTeacherUser(string $name, int $kode): array
    {
        $teacher = Teacher::create([
            'nama_guru' => $name,
            'kode_guru' => $kode,
            'is_active' => true,
        ]);

        $user = User::create([
            'name' => $name,
            'email' => 'guru_' . $kode . '_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $teacher->id_guru,
        ]);

        return [$teacher, $user];
    }

    public function test_teacher_cannot_advance_to_tp2_until_tp1_has_material_meeting_and_grading(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'default_kkm' => 75,
        ]);

        [$guru, $userGuru] = $this->createTeacherUser('Pak Budi Informatika', 301);

        $kelas = Clas::create([
            'nama_kelas' => 'X TKJ 1',
            'tingkat' => 'X',
            'jurusan' => 'TJKT',
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru->id_guru,
            'is_active' => true,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Informatika',
            'kategori_mapel' => 'Kejuruan',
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
            'nis' => '260001',
            'nama_siswa' => 'Siswa Uji',
            'id_kelas' => $kelas->id_kelas,
        ]);

        $cp = CurriculumCp::create([
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-INF-1',
            'judul_cp' => 'Berpikir Komputasional',
            'deskripsi_cp' => 'Capaian berpikir komputasional kelas X',
            'urutan' => 1,
            'status' => 'AKTIF',
        ]);

        $tp1 = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1.1',
            'deskripsi_tp' => 'Dekomposisi masalah komputasional',
            'urutan' => 1,
            'status_tp' => 'AKTIF',
        ]);

        $tp2 = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1.2',
            'deskripsi_tp' => 'Algoritma & pengenalan pola',
            'urutan' => 2,
            'status_tp' => 'AKTIF',
        ]);

        $slotTp2 = TpAssessmentSlot::create([
            'id_tp' => $tp2->id_tp,
            'urutan' => 1,
            'judul' => 'Latihan Algoritma',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'UPLOAD_FILE',
            'wajib_urut' => true,
        ]);

        $session = KbmSession::create([
            'tanggal' => now()->toDateString(),
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'jam_ke' => 1,
            'jumlah_jp' => 2,
            'mode_sesi' => 'SIMPLE',
            'id_guru_terjadwal' => $guru->id_guru,
            'id_guru_aktual' => $guru->id_guru,
            'status_sesi' => 'AKTIF',
        ]);

        // 0) Perencanaan DRAFT pada TP-1.2 tetap diizinkan agar penyusunan perangkat semester tidak macet
        $this->actingAs($userGuru)
            ->post("/guru/perangkat-pembelajaran/tp/{$tp2->id_tp}/slots", [
                'target_class_ids' => [$kelas->id_kelas],
                'slots' => [[
                    'judul' => 'Draft Tugas TP-1.2',
                    'fungsi_asesmen' => 'SUMATIF',
                    'jenis_kegiatan' => 'TUGAS',
                    'bentuk_bukti' => 'UPLOAD_FILE',
                    'wajib_urut' => true,
                    'class_status' => 'DRAFT',
                ]],
            ])
            ->assertRedirect();

        // 1) Mengaktifkan/melanjutkan ke TP-1.2 saat TP-1.1 masih 0/3 syarat harus DITOLAK
        $this->actingAs($userGuru)
            ->post("/guru/sesi-kbm/{$session->id}/presensi", [
                'id_cp' => $cp->id_cp,
                'id_tp' => $tp2->id_tp,
                'materi_log' => 'Coba lompat ke TP-1.2',
                'students' => [['id' => $siswa->id_siswa, 'status' => 'HADIR']],
            ])
            ->assertSessionHasErrors('id_tp');

        $this->actingAs($userGuru)
            ->post("/guru/sesi-kbm/{$session->id}/tugaskan-slot", [
                'id_slot' => $slotTp2->id_slot,
                'deadline_mode' => 'TANPA_BATAS',
            ])
            ->assertSessionHasErrors('id_slot');

        $this->actingAs($userGuru)
            ->post("/guru/perangkat-pembelajaran/tp/{$tp2->id_tp}/quick-task", [
                'class_ids' => [$kelas->id_kelas],
                'judul' => 'Tugas Aktif TP-1.2',
                'fungsi_asesmen' => 'SUMATIF',
                'jenis_kegiatan' => 'TUGAS',
                'bentuk_bukti' => 'UPLOAD_FILE',
                'status' => 'AKTIF',
                'deadline_mode' => 'TANPA_BATAS',
            ])
            ->assertSessionHasErrors('status');

        // 2) Penuhi Syarat 1: Upload / tautkan Materi pada TP-1.1
        $materi = CpMaterial::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $guru->id_guru,
            'judul_materi' => 'Modul Dekomposisi',
            'tautan_url' => 'https://example.com/modul',
            'urutan' => 1,
        ]);
        $tp1->cpMaterials()->syncWithoutDetaching([$materi->id_cp_material]);

        // Masih ditolak karena pertemuan KBM & penilaian TP-1.1 belum terpenuhi
        $this->actingAs($userGuru)
            ->post("/guru/sesi-kbm/{$session->id}/buat-tugas-tp", [
                'id_tp' => $tp2->id_tp,
                'judul' => 'Masih Terkunci',
                'fungsi_asesmen' => 'SUMATIF',
                'jenis_kegiatan' => 'TUGAS',
                'bentuk_bukti' => 'UPLOAD_FILE',
                'deadline_mode' => 'TANPA_BATAS',
            ])
            ->assertSessionHasErrors('id_tp');

        // 3) Penuhi Syarat 2: Laksanakan 1 pertemuan KBM pada TP-1.1
        $this->actingAs($userGuru)
            ->post("/guru/sesi-kbm/{$session->id}/presensi", [
                'id_cp' => $cp->id_cp,
                'id_tp' => $tp1->id_tp,
                'id_cp_material' => $materi->id_cp_material,
                'materi_log' => 'Mengajar TP-1.1 dekomposisi',
                'students' => [['id' => $siswa->id_siswa, 'status' => 'HADIR']],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        // Masih ditolak karena penilaian siswa pada TP-1.1 belum ada
        $this->actingAs($userGuru)
            ->post("/guru/perangkat-pembelajaran/tp/{$tp2->id_tp}/quick-task", [
                'class_ids' => [$kelas->id_kelas],
                'judul' => 'Belum Dinilai TP1',
                'fungsi_asesmen' => 'SUMATIF',
                'jenis_kegiatan' => 'TUGAS',
                'bentuk_bukti' => 'UPLOAD_FILE',
                'status' => 'AKTIF',
                'deadline_mode' => 'TANPA_BATAS',
            ])
            ->assertSessionHasErrors('status');

        // 4) Penuhi Syarat 3: Berikan minimal 1 penilaian siswa pada TP-1.1
        $tugasTp1 = Assignment::create([
            'id_tp' => $tp1->id_tp,
            'id_mapel' => $mapel->id_mapel,
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'urutan_tp' => 1,
            'judul' => 'Tugas TP-1.1',
            'tipe' => 'HARIAN',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'INPUT_GURU',
            'status' => 'AKTIF',
        ]);

        AssignmentSubmission::create([
            'id_tugas' => $tugasTp1->id_tugas,
            'id_siswa' => $siswa->id_siswa,
            'file_path' => '',
            'file_name' => 'Penilaian Langsung Guru',
            'file_type' => 'text/plain',
            'file_size' => 0,
            'submitted_at' => now(),
            'first_submitted_at' => now(),
            'status' => 'DINILAI',
            'nilai' => 88,
            'graded_at' => now(),
        ]);

        // Sekarang semua 3 syarat TP-1.1 terpenuhi -> TP-1.2 TERBUKA!
        $session2 = KbmSession::create([
            'tanggal' => now()->toDateString(),
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'jam_ke' => 3,
            'jumlah_jp' => 2,
            'mode_sesi' => 'SIMPLE',
            'id_guru_terjadwal' => $guru->id_guru,
            'id_guru_aktual' => $guru->id_guru,
            'status_sesi' => 'AKTIF',
        ]);

        $this->actingAs($userGuru)
            ->post("/guru/sesi-kbm/{$session2->id}/presensi", [
                'id_cp' => $cp->id_cp,
                'id_tp' => $tp2->id_tp,
                'materi_log' => 'Lanjut ke TP-1.2 setelah TP-1.1 tuntas',
                'students' => [['id' => $siswa->id_siswa, 'status' => 'HADIR']],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->actingAs($userGuru)
            ->post("/guru/sesi-kbm/{$session2->id}/buat-tugas-tp", [
                'id_tp' => $tp2->id_tp,
                'judul' => 'Tugas Resmi TP-1.2',
                'fungsi_asesmen' => 'SUMATIF',
                'jenis_kegiatan' => 'TUGAS',
                'bentuk_bukti' => 'UPLOAD_FILE',
                'deadline_mode' => 'TANPA_BATAS',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        // Verifikasi payload Inertia menampilkan teacher_progress lengkap
        $this->actingAs($userGuru)
            ->get("/guru/perangkat-pembelajaran?id_mapel={$mapel->id_mapel}&id_kelas={$kelas->id_kelas}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Guru/PerangkatPembelajaran')
                ->where('cps.0.tps.0.teacher_progress.is_complete', true)
                ->where('cps.0.tps.0.teacher_progress.criteria_done', 3)
                ->where('cps.0.tps.1.teacher_progress.gate_unlocked', true)
            );
    }

    public function test_admin_laporan_performa_includes_teacher_tp_achievement_progress(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'default_kkm' => 75,
        ]);

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_eval_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        [$guruA, ] = $this->createTeacherUser('Guru Alpha', 401);
        [$guruB, ] = $this->createTeacherUser('Guru Beta', 402);

        $kelas = Clas::create([
            'nama_kelas' => 'XI RPL 1',
            'tingkat' => 'XI',
            'jurusan' => 'RPL',
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guruA->id_guru,
            'is_active' => true,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Pemrograman Web',
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'is_active' => true,
        ]);

        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guruA->id_guru]);
        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guruB->id_guru]);

        $siswa = Student::create([
            'nis' => '260099',
            'nama_siswa' => 'Siswa RPL',
            'id_kelas' => $kelas->id_kelas,
        ]);

        $cp1 = CurriculumCp::create([
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guruA->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-WEB-1',
            'judul_cp' => 'Frontend',
            'deskripsi_cp' => 'Pengembangan antarmuka web',
            'urutan' => 1,
            'status' => 'AKTIF',
        ]);
        $cp2 = CurriculumCp::create([
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guruB->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-WEB-2',
            'judul_cp' => 'Backend',
            'deskripsi_cp' => 'Pengembangan layanan backend',
            'urutan' => 2,
            'status' => 'AKTIF',
        ]);

        // Klaim team teaching agar CP-1 diampu Guru A & CP-2 diampu Guru B
        CpClassTeacher::create(['id_cp' => $cp1->id_cp, 'id_kelas' => $kelas->id_kelas, 'id_guru' => $guruA->id_guru]);
        CpClassTeacher::create(['id_cp' => $cp2->id_cp, 'id_kelas' => $kelas->id_kelas, 'id_guru' => $guruB->id_guru]);

        $tp1 = LearningObjective::create([
            'id_cp' => $cp1->id_cp, 'id_mapel' => $mapel->id_mapel, 'id_guru' => $guruA->id_guru,
            'academic_year' => '2026/2027', 'semester' => 'GANJIL', 'kode_tp' => 'TP-W1', 'deskripsi_tp' => 'HTML CSS', 'urutan' => 1, 'status_tp' => 'AKTIF',
        ]);
        $tp2 = LearningObjective::create([
            'id_cp' => $cp1->id_cp, 'id_mapel' => $mapel->id_mapel, 'id_guru' => $guruA->id_guru,
            'academic_year' => '2026/2027', 'semester' => 'GANJIL', 'kode_tp' => 'TP-W2', 'deskripsi_tp' => 'JS DOM', 'urutan' => 2, 'status_tp' => 'AKTIF',
        ]);
        LearningObjective::create([
            'id_cp' => $cp2->id_cp, 'id_mapel' => $mapel->id_mapel, 'id_guru' => $guruB->id_guru,
            'academic_year' => '2026/2027', 'semester' => 'GANJIL', 'kode_tp' => 'TP-W3', 'deskripsi_tp' => 'REST API', 'urutan' => 1, 'status_tp' => 'AKTIF',
        ]);

        // Guru A: TP-W1 lengkap 3/3; TP-W2 baru materi (1/3)
        $mat1 = CpMaterial::create(['id_cp' => $cp1->id_cp, 'id_guru' => $guruA->id_guru, 'judul_materi' => 'HTML5', 'urutan' => 1]);
        $mat2 = CpMaterial::create(['id_cp' => $cp1->id_cp, 'id_guru' => $guruA->id_guru, 'judul_materi' => 'JS', 'urutan' => 2]);
        $tp1->cpMaterials()->syncWithoutDetaching([$mat1->id_cp_material]);
        $tp2->cpMaterials()->syncWithoutDetaching([$mat2->id_cp_material]);

        KbmSession::create([
            'tanggal' => '2026-08-10',
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'jam_ke' => 1,
            'jumlah_jp' => 2,
            'mode_sesi' => 'SIMPLE',
            'id_guru_terjadwal' => $guruA->id_guru,
            'id_guru_aktual' => $guruA->id_guru,
            'id_cp' => $cp1->id_cp,
            'id_tp' => $tp1->id_tp,
            'status_sesi' => 'SELESAI',
        ]);

        $asg = Assignment::create([
            'id_tp' => $tp1->id_tp, 'id_mapel' => $mapel->id_mapel, 'id_kelas' => $kelas->id_kelas, 'id_guru' => $guruA->id_guru,
            'academic_year' => '2026/2027', 'semester' => 'GANJIL', 'urutan_tp' => 1,
            'judul' => 'Praktik HTML', 'tipe' => 'HARIAN', 'fungsi_asesmen' => 'SUMATIF', 'jenis_kegiatan' => 'TUGAS', 'bentuk_bukti' => 'UPLOAD_FILE', 'status' => 'AKTIF',
        ]);
        AssignmentSubmission::create([
            'id_tugas' => $asg->id_tugas,
            'id_siswa' => $siswa->id_siswa,
            'file_path' => '',
            'file_name' => 'Penilaian Langsung Guru',
            'file_type' => 'text/plain',
            'file_size' => 0,
            'submitted_at' => now(),
            'first_submitted_at' => now(),
            'status' => 'DINILAI',
            'nilai' => 92,
            'graded_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/laporan-performa?semester=GANJIL&year=2026')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/LaporanPerforma')
                ->where('academicYear', '2026/2027')
                ->where('tpProgressReport.0.nama_guru', 'Guru Alpha')
                ->where('tpProgressReport.0.total_tp_target', 2)
                ->where('tpProgressReport.0.materi_done', 2)
                ->where('tpProgressReport.0.pertemuan_done', 1)
                ->where('tpProgressReport.0.penilaian_done', 1)
                ->where('tpProgressReport.0.tp_tuntas', 1)
                ->where('tpProgressReport.0.progress_pct', 50)
                ->where('tpProgressReport.0.predikat', 'Cukup')
                ->where('tpProgressReport.1.nama_guru', 'Guru Beta')
                ->where('tpProgressReport.1.total_tp_target', 1)
                ->where('tpProgressReport.1.tp_tuntas', 0)
                ->where('tpProgressReport.1.progress_pct', 0)
                ->where('tpProgressReport.1.predikat', 'Perlu Pembinaan')
            );
    }
}
