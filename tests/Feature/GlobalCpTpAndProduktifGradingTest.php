<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CpMaterial;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\SchoolGradingConfig;
use App\Models\Student;
use App\Models\StudentAssessmentScore;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GlobalCpTpAndProduktifGradingTest extends TestCase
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

    public function test_shared_global_cp_tp_respects_admin_lock_while_materials_stay_personal(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'operation_mode' => 'SIMPLE',
            'simple_mode' => true,
            'allow_global_cp_tp_edit' => true,
        ]);

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        [$guruA, $userA] = $this->createTeacherUser('Guru A', 101);
        [$guruB, $userB] = $this->createTeacherUser('Guru B', 102);

        $subject = Subject::create([
            'nama_mapel' => 'Matematika',
            'kategori_mapel' => 'Umum',
            'kkm' => 75,
            'is_active' => true,
        ]);

        $kelasA = Clas::create(['nama_kelas' => 'X TKJ 1', 'tingkat' => 'X', 'jurusan' => 'TJKT', 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $kelasB = Clas::create(['nama_kelas' => 'X TKJ 2', 'tingkat' => 'X', 'jurusan' => 'TJKT', 'shift_operasional' => 'PAGI', 'is_active' => true]);

        ClassSubject::create(['id_kelas' => $kelasA->id_kelas, 'id_mapel' => $subject->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guruA->id_guru]);
        ClassSubject::create(['id_kelas' => $kelasB->id_kelas, 'id_mapel' => $subject->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guruB->id_guru]);

        // 1. Saat momen dibuka, Guru A membuat CP (dengan Elemen) + TP
        $this->actingAs($userA)->post('/guru/perangkat-pembelajaran/cp', [
            'id_mapel' => $subject->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'fase' => 'E',
            'elemen' => 'Bilangan',
            'kode_cp' => 'CP-1',
            'judul_cp' => 'Eksponen & Logaritma',
            'deskripsi_cp' => 'Memahami konsep eksponen.',
        ])->assertRedirect();

        $cp = CurriculumCp::firstOrFail();
        $this->assertEquals('Bilangan', $cp->elemen);
        $this->assertTrue((bool) $cp->is_global);

        // 2. Guru B melihat CP global yang sama & dapat mengubahnya saat momen masih dibuka
        $this->actingAs($userB)->get('/guru/perangkat-pembelajaran')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Guru/PerangkatPembelajaran')
                ->where('allowGlobalCpTpEdit', true)
                ->has('cps', 1)
                ->where('cps.0.elemen', 'Bilangan')
            );

        $this->actingAs($userB)->put("/guru/perangkat-pembelajaran/cp/{$cp->id_cp}", [
            'fase' => 'E',
            'elemen' => 'Bilangan Real',
            'kode_cp' => 'CP-1',
            'judul_cp' => 'Eksponen & Logaritma (Revisi)',
            'deskripsi_cp' => 'Memahami konsep eksponen dan logaritma.',
        ])->assertRedirect();

        $cp->refresh();
        $this->assertEquals('Bilangan Real', $cp->elemen);
        $this->assertEquals($guruB->id_guru, $cp->updated_by);

        // 3. Guru A import massal CP-TP via Excel endpoint
        $this->actingAs($userA)->post('/guru/perangkat-pembelajaran/import-cp-tp', [
            'id_mapel' => $subject->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'rows' => [
                [
                    'elemen' => 'Aljabar',
                    'kode_cp' => 'CP-2',
                    'judul_cp' => 'SPLDV',
                    'deskripsi_cp' => 'Sistem persamaan linear.',
                    'kode_tp' => 'TP-2.1',
                    'deskripsi_tp' => 'Menyelesaikan SPLDV.',
                    'batas_kktp' => 78,
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('curriculum_cps', ['kode_cp' => 'CP-2', 'elemen' => 'Aljabar']);
        $this->assertDatabaseHas('learning_objectives', ['kode_tp' => 'TP-2.1', 'batas_kktp' => 78]);

        // 4. Admin menutup/mengunci momen CP-TP global
        $this->actingAs($admin)->post('/admin/kurikulum-setting/mode', [
            'operation_mode' => 'SIMPLE',
            'allow_global_cp_tp_edit' => false,
        ])->assertRedirect();

        $this->assertTrue((bool) AppSetting::current()->simple_mode);
        $this->assertFalse((bool) AppSetting::current()->allow_global_cp_tp_edit);

        // 5. Setelah dikunci, edit CP/TP ditolak 403, tetapi Materi personal tetap terbuka & terisolasi per guru
        $this->actingAs($userA)->post('/guru/perangkat-pembelajaran/cp', [
            'id_mapel' => $subject->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-3',
            'judul_cp' => 'Ditolak',
            'deskripsi_cp' => 'Harusnya 403',
        ])->assertStatus(403);

        $this->actingAs($userA)->post("/guru/perangkat-pembelajaran/cp/{$cp->id_cp}/materi", [
            'judul_materi' => 'Modul Pak Guru A',
            'ringkasan' => 'Materi khusus kelas A',
        ])->assertRedirect();

        $this->actingAs($userB)->post("/guru/perangkat-pembelajaran/cp/{$cp->id_cp}/materi", [
            'judul_materi' => 'Modul Bu Guru B',
            'ringkasan' => 'Materi khusus kelas B',
        ])->assertRedirect();

        $this->assertEquals(2, CpMaterial::count());

        $this->actingAs($userA)->get('/guru/perangkat-pembelajaran')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('allowGlobalCpTpEdit', false)
                ->has('cps.0.materials', 1)
                ->where('cps.0.materials.0.judul_materi', 'Modul Pak Guru A')
            );
    }

    public function test_productive_sub_subjects_merge_into_one_report_score_with_null_safeguard(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
        ]);

        SchoolGradingConfig::query()->update(['is_active' => false]);
        SchoolGradingConfig::create([
            'tipe_rapor' => 'AKHIR_SEMESTER',
            'is_active' => true,
            'skema_penilaian' => 'KOMBINASI_TP_SAS',
            'bobot_sumatif_tp' => 0,
            'bobot_sts' => 0,
            'bobot_sas' => 100,
        ]);

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_prod_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        [$guru1] = $this->createTeacherUser('Guru Bisnis TI', 201);
        [$guru2] = $this->createTeacherUser('Guru Jaringan', 202);

        $sub1 = Subject::create([
            'nama_mapel' => 'Bisnis Teknologi Informasi',
            'grup_rapor_produktif' => 'Dasar-Dasar TJKT',
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'is_active' => true,
        ]);
        $sub2 = Subject::create([
            'nama_mapel' => 'Teknologi Jaringan Komputer',
            'grup_rapor_produktif' => 'Dasar-Dasar TJKT',
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'is_active' => true,
        ]);

        $kelas = Clas::create(['nama_kelas' => 'X TKJ 1', 'tingkat' => 'X', 'jurusan' => 'TJKT', 'shift_operasional' => 'PAGI', 'is_active' => true]);
        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $sub1->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guru1->id_guru]);
        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $sub2->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guru2->id_guru]);

        $s1 = Student::create(['nis' => '1001', 'nama_siswa' => 'Andi Lengkap', 'id_kelas' => $kelas->id_kelas]);
        $s2 = Student::create(['nis' => '1002', 'nama_siswa' => 'Budi Parsial', 'id_kelas' => $kelas->id_kelas]);

        $bab1 = \App\Models\Bab::create(['id_mapel' => $sub1->id_mapel, 'nama_bab' => 'Bab 1', 'urutan' => 1, 'semester' => 'GANJIL']);
        $bab2 = \App\Models\Bab::create(['id_mapel' => $sub2->id_mapel, 'nama_bab' => 'Bab 1', 'urutan' => 1, 'semester' => 'GANJIL']);

        $sas1 = Assessment::create([
            'id_bab' => $bab1->id_bab,
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $sub1->id_mapel,
            'id_guru' => $guru1->id_guru,
            'nama_asesmen' => 'PAS Bisnis TI',
            'kategori' => 'SUMATIF',
            'bentuk_asesmen' => 'SAS',
            'status' => 'SELESAI',
        ]);
        $sas2 = Assessment::create([
            'id_bab' => $bab2->id_bab,
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $sub2->id_mapel,
            'id_guru' => $guru2->id_guru,
            'nama_asesmen' => 'PAS Teknologi Jaringan',
            'kategori' => 'SUMATIF',
            'bentuk_asesmen' => 'SAS',
            'status' => 'SELESAI',
        ]);

        // Andi lengkap: 80 dan 90 -> rata-rata 85 (2/2)
        StudentAssessmentScore::create(['id_assessment' => $sas1->id_assessment, 'id_siswa' => $s1->id_siswa, 'nilai' => 80]);
        StudentAssessmentScore::create(['id_assessment' => $sas2->id_assessment, 'id_siswa' => $s1->id_siswa, 'nilai' => 90]);

        // Budi parsial: 80 dan NULL -> tetap 80 (1/2), tidak dijatuhkan oleh 0
        StudentAssessmentScore::create(['id_assessment' => $sas1->id_assessment, 'id_siswa' => $s2->id_siswa, 'nilai' => 80]);

        $this->actingAs($admin)->get("/admin/rapor?id_kelas={$kelas->id_kelas}&tipe=SAS")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/RaporLeger')
                ->has('legerSubjects', 1)
                ->where('legerSubjects.0.nama_resmi', 'Dasar-Dasar TJKT')
                ->where('legerSubjects.0.is_grouped_produktif', true)
                ->where('legerSubjects.0.total_sub_mapel', 2)
                ->where('legerRows.0.nilai_map.' . $sub1->id_mapel, 85)
                ->where('legerRows.0.kelengkapan_map.' . $sub1->id_mapel . '.filled', 2)
                ->where('legerRows.1.nilai_map.' . $sub1->id_mapel, 80)
                ->where('legerRows.1.kelengkapan_map.' . $sub1->id_mapel . '.filled', 1)
            );
    }

    public function test_produktif_subject_allows_multiple_teachers_in_same_class_while_umum_replaces_single_teacher(): void
    {
        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_multi_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        [$guru1] = $this->createTeacherUser('Guru Produktif 1', 301);
        [$guru2] = $this->createTeacherUser('Guru Produktif 2', 302);

        $kelas = Clas::create(['nama_kelas' => 'XI TKJ 1', 'tingkat' => 'XI', 'jurusan' => 'TJKT', 'shift_operasional' => 'PAGI', 'is_active' => true]);

        $produktif = Subject::create([
            'nama_mapel' => 'Konsentrasi Keahlian TKJ',
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'is_active' => true,
        ]);

        $umum = Subject::create([
            'nama_mapel' => 'Bahasa Indonesia',
            'kategori_mapel' => 'Umum',
            'kkm' => 75,
            'is_active' => true,
        ]);

        // Produktif: dua guru berbeda di kelas & mapel yang sama tidak saling menimpa
        $this->actingAs($admin)->post('/admin/kurikulum-kelas', [
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $produktif->id_mapel,
            'durasi_jp' => 6,
            'id_guru_mutlak' => $guru1->id_guru,
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/kurikulum-kelas', [
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $produktif->id_mapel,
            'durasi_jp' => 6,
            'id_guru_mutlak' => $guru2->id_guru,
        ])->assertRedirect();

        $this->assertEquals(2, ClassSubject::where('id_kelas', $kelas->id_kelas)->where('id_mapel', $produktif->id_mapel)->count());

        // Umum: tetap 1 guru per kelas & mapel (guru kedua menggantikan guru pertama)
        $this->actingAs($admin)->post('/admin/kurikulum-kelas', [
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $umum->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru1->id_guru,
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/kurikulum-kelas', [
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $umum->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru2->id_guru,
        ])->assertRedirect();

        $this->assertEquals(1, ClassSubject::where('id_kelas', $kelas->id_kelas)->where('id_mapel', $umum->id_mapel)->count());
        $this->assertEquals($guru2->id_guru, ClassSubject::where('id_kelas', $kelas->id_kelas)->where('id_mapel', $umum->id_mapel)->value('id_guru_mutlak'));
    }

    public function test_admin_can_input_global_cp_tp_even_when_teacher_lock_is_closed(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'allow_global_cp_tp_edit' => false,
        ]);

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_perangkat_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        [$guru, $userGuru] = $this->createTeacherUser('Guru Informatika', 401);
        $kelas = Clas::create(['nama_kelas' => 'X TKJ 1', 'tingkat' => 'X', 'jurusan' => 'TKJ', 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $subject = Subject::create([
            'nama_mapel' => 'Informatika (X)',
            'kategori_mapel' => 'UMUM',
            'tingkat' => 'X',
            'kkm' => 75,
            'is_active' => true,
        ]);
        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $subject->id_mapel, 'durasi_jp' => 3, 'id_guru_mutlak' => $guru->id_guru]);

        $this->actingAs($admin)->get('/admin/perangkat-pembelajaran')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/PerangkatPembelajaran'));

        $this->actingAs($admin)->post('/admin/perangkat-pembelajaran/cp-fase', [
            'id_mapel' => $subject->id_mapel,
            'cp_fase_umum' => 'CP Fase E Informatika',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/perangkat-pembelajaran/cp', [
            'id_mapel' => $subject->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'fase' => 'E',
            'elemen' => 'Berpikir Komputasional',
            'kode_cp' => 'CP-1',
            'judul_cp' => 'Algoritma & Pemecahan Masalah',
            'deskripsi_cp' => 'Siswa mampu menerapkan berpikir komputasional.',
        ])->assertRedirect();

        $cp = CurriculumCp::firstOrFail();

        $this->actingAs($admin)->post("/admin/perangkat-pembelajaran/cp/{$cp->id_cp}/tp", [
            'kode_tp' => 'TP-1.1',
            'deskripsi_tp' => 'Menyusun algoritma sederhana.',
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 2,
        ])->assertRedirect();

        $this->actingAs($userGuru)->get('/guru/perangkat-pembelajaran')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('subjects.0.cp_fase_umum', 'CP Fase E Informatika')
                ->has('cps', 1)
                ->where('cps.0.elemen', 'Berpikir Komputasional')
                ->has('cps.0.tps', 1)
            );
    }

    public function test_shared_public_pengisian_bersama_link_respects_token_and_admin_toggle(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'allow_global_cp_tp_edit' => true,
            'shared_cp_tp_token' => 'token-besok-123',
        ]);

        $subject = Subject::create([
            'nama_mapel' => 'Matematika (X)',
            'kategori_mapel' => 'UMUM',
            'tingkat' => 'X',
            'kkm' => 75,
            'is_active' => true,
        ]);

        // Token salah -> 404
        $this->get('/pengisian-bersama/salah-token')->assertNotFound();

        // Token benar & dibuka -> 200 dengan progres 0%
        $this->get('/pengisian-bersama/token-besok-123')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Public/PengisianBersama')
                ->where('isLocked', false)
                ->where('progressSummary.total_subjects', 1)
                ->where('progressSummary.complete_subjects', 0)
            );

        // Isi CP Fase + Elemen + TP melalui link bersama
        $this->post('/pengisian-bersama/token-besok-123/cp-fase', [
            'id_mapel' => $subject->id_mapel,
            'cp_fase_umum' => 'CP Fase E Matematika',
        ])->assertRedirect();

        $guru = Teacher::create(['nama_guru' => 'Guru Matematika', 'kode_guru' => 501, 'is_active' => true]);

        $this->post('/pengisian-bersama/token-besok-123/cp', [
            'id_mapel' => $subject->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'EL-1',
            'elemen' => 'Bilangan',
            'deskripsi_cp' => 'Memahami bilangan real.',
        ])->assertRedirect();

        $cp = CurriculumCp::firstOrFail();

        $this->post("/pengisian-bersama/token-besok-123/cp/{$cp->id_cp}/tp", [
            'id_guru' => $guru->id_guru,
            'kode_tp' => 'TP-1.1',
            'deskripsi_tp' => 'Operasi bilangan berpangkat.',
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 1,
        ])->assertRedirect();

        // Progres naik menjadi 100% (1/1)
        $this->get('/pengisian-bersama/token-besok-123')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('progressSummary.complete_subjects', 1)
                ->where('progressSummary.percent', 100)
                ->where('subjects.0.ganjil_elemen', 1)
                ->where('subjects.0.ganjil_tp', 1)
            );

        // Setelah Admin tutup -> GET menampilkan isLocked = true, POST ditolak 403
        AppSetting::current()->update(['allow_global_cp_tp_edit' => false]);

        $this->get('/pengisian-bersama/token-besok-123')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('isLocked', true));

        $this->post('/pengisian-bersama/token-besok-123/cp-fase', [
            'id_mapel' => $subject->id_mapel,
            'cp_fase_umum' => 'Ditolak',
        ])->assertStatus(403);

        // Uji rentang tanggal: dibuka, tetapi tanggal hari ini di luar rentang -> tetap terkunci
        AppSetting::current()->update([
            'allow_global_cp_tp_edit' => true,
            'global_cp_tp_start_date' => now()->addDays(2)->toDateString(),
            'global_cp_tp_deadline' => now()->addDays(5)->toDateString(),
        ]);

        $this->get('/pengisian-bersama/token-besok-123')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('isLocked', true));

        $this->post('/pengisian-bersama/token-besok-123/cp-fase', [
            'id_mapel' => $subject->id_mapel,
            'cp_fase_umum' => 'Belum Waktunya',
        ])->assertStatus(403);

        // Di dalam rentang tanggal -> terbuka kembali
        AppSetting::current()->update([
            'global_cp_tp_start_date' => now()->subDay()->toDateString(),
            'global_cp_tp_deadline' => now()->addDay()->toDateString(),
        ]);

        $this->get('/pengisian-bersama/token-besok-123')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('isLocked', false));
    }

    public function test_only_sutrisno763_owner_can_switch_operation_mode_while_other_admins_are_locked_to_simple(): void
    {
        AppSetting::current()->update([
            'operation_mode' => 'SIMPLE',
            'simple_mode' => true,
        ]);

        $regularAdmin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'kurikulum_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $ownerAdmin = User::create([
            'name' => 'Sutrisno Owner',
            'email' => 'sutrisno763@gmail.com',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        // Admin biasa tidak boleh ubah mode operasional -> 403
        $this->actingAs($regularAdmin)->get('/admin/kurikulum-setting')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.is_owner', false));

        $this->actingAs($regularAdmin)->post('/admin/kurikulum-setting/mode', [
            'operation_mode' => 'PRO',
        ])->assertStatus(403);

        // Admin biasa tetap boleh buka momen penyusunan CP-TP global
        $this->actingAs($regularAdmin)->post('/admin/kurikulum-setting/mode', [
            'operation_mode' => 'SIMPLE',
            'allow_global_cp_tp_edit' => true,
        ])->assertRedirect();

        // Akun sutrisno763 bebas ubah mode
        $this->actingAs($ownerAdmin)->get('/admin/kurikulum-setting')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.is_owner', true));

        $this->actingAs($ownerAdmin)->post('/admin/kurikulum-setting/mode', [
            'operation_mode' => 'PRO',
        ])->assertRedirect();

        $this->assertEquals('PRO', AppSetting::current()->operation_mode);
    }
}
