<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\KbmSession;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProductionAuditFixesTest extends TestCase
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

    public function test_admin_events_and_guru_nilai_sumatif_redirect_and_walikelas_tugas_work(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        [$guruA, $userA] = $this->createTeacherUser('Guru A', 201);
        [$guruB, $userB] = $this->createTeacherUser('Guru B', 202);

        $kelas = Clas::create([
            'nama_kelas' => 'XI TKJ 1',
            'tingkat' => 'XI',
            'jurusan' => 'TJKT',
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guruA->id_guru,
            'is_active' => true,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Konsentrasi Keahlian TKJ (XI)',
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'is_active' => true,
        ]);

        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guruA->id_guru]);
        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guruB->id_guru]);

        // 1. Admin /admin/events POST + DELETE work without 404
        $this->actingAs($admin)->post('/admin/events', [
            'nama_event' => 'Rapat Guru',
            'tanggal' => '2026-12-20',
            'target_shift' => 'SEMUA',
        ])->assertRedirect();

        $this->assertDatabaseHas('events', ['nama_event' => 'Rapat Guru']);

        // 2. Guru /guru/nilai-sumatif redirects cleanly to guru.nilai-akhir (no RouteNotFoundException 500)
        $this->actingAs($userA)->get('/guru/nilai-sumatif')
            ->assertRedirect(route('guru.nilai-akhir'));

        // 3. Wali Kelas /walikelas/tugas renders without teacherMutlak 500 error & deduplicates multi-guru mapel
        $this->actingAs($userA)->get('/walikelas/tugas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('WaliKelas/Tugas/Index')
                ->has('summaryPerMapel', 1)
            );
    }

    public function test_multi_guru_produktif_and_global_cp_tp_work_end_to_end(): void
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
            'email' => 'sutrisno763@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        [$guruA, $userA] = $this->createTeacherUser('Guru Produktif A', 301);
        [$guruB, $userB] = $this->createTeacherUser('Guru Produktif B', 302);

        $kelas = Clas::create(['nama_kelas' => 'XI TKJ 1', 'tingkat' => 'XI', 'jurusan' => 'TJKT', 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $kelasTarget = Clas::create(['nama_kelas' => 'XI TKJ 2', 'tingkat' => 'XI', 'jurusan' => 'TJKT', 'shift_operasional' => 'PAGI', 'is_active' => true]);

        Student::create(['nis' => '99001', 'nama_siswa' => 'Siswa Satu', 'id_kelas' => $kelas->id_kelas]);

        $mapel = Subject::create([
            'nama_mapel' => 'Konsentrasi Keahlian TKJ (XI)',
            'kategori_mapel' => 'Kejuruan',
            'grup_rapor_produktif' => 'Konsentrasi Keahlian TKJ',
            'kkm' => 75,
            'is_active' => true,
        ]);

        $csA = ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guruA->id_guru]);
        $csB = ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guruB->id_guru]);

        // 1. Copy class_subjects preserves both productive teachers in target class
        $this->actingAs($admin)->post('/admin/kurikulum-kelas/copy', [
            'source_kelas_id' => $kelas->id_kelas,
            'target_kelas_id' => $kelasTarget->id_kelas,
        ])->assertRedirect();

        $this->assertEquals(
            2,
            ClassSubject::where('id_kelas', $kelasTarget->id_kelas)->where('id_mapel', $mapel->id_mapel)->count()
        );

        // 2. Admin creates Global CP + TP (owned by Guru A as fallback owner)
        $cp = CurriculumCp::create([
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guruA->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-1',
            'judul_cp' => 'Routing & Switching',
            'deskripsi_cp' => 'Mengkonfigurasi jaringan.',
            'urutan' => 1,
            'status' => 'AKTIF',
            'is_global' => true,
        ]);

        $tp1 = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $guruA->id_guru,
            'id_mapel' => $mapel->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1',
            'deskripsi_tp' => 'Konfigurasi VLAN',
            'target_penilaian_sumatif' => 1,
            'urutan' => 1,
            'status_tp' => 'AKTIF',
            'is_global' => true,
        ]);

        $tp2 = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $guruA->id_guru,
            'id_mapel' => $mapel->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-2',
            'deskripsi_tp' => 'Konfigurasi Routing',
            'target_penilaian_sumatif' => 1,
            'urutan' => 2,
            'status_tp' => 'AKTIF',
            'is_global' => true,
        ]);

        // 3. Guru B (co-teacher, NOT owner of TP) can save slots & create cross-TP assessment without 403/422
        $this->actingAs($userB)->post("/guru/perangkat-pembelajaran/tp/{$tp1->id_tp}/slots", [
            'slots' => [[
                'judul' => 'Praktik VLAN',
                'fungsi_asesmen' => 'SUMATIF',
                'jenis_kegiatan' => 'PRAKTIK',
                'bentuk_bukti' => 'INPUT_GURU',
                'wajib_urut' => true,
                'class_status' => 'AKTIF',
            ]],
            'target_class_ids' => [$kelas->id_kelas],
        ])->assertRedirect();

        $this->actingAs($userB)->post('/guru/perangkat-pembelajaran/cross-tp', [
            'id_mapel' => $mapel->id_mapel,
            'id_kelas' => $kelas->id_kelas,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'judul' => 'UH Gabungan Produktif',
            'bentuk_bukti' => 'INPUT_GURU',
            'status' => 'AKTIF',
            'has_deadline' => false,
            'tp_ids' => [$tp1->id_tp, $tp2->id_tp],
        ])->assertRedirect();

        // 4. Both Guru A and Guru B can open their own Mode Sederhana session on the same day
        $this->actingAs($userA)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $csA->id_class_subject,
        ])->assertRedirect();

        $this->actingAs($userB)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $csB->id_class_subject,
        ])->assertRedirect();

        $sessionA = KbmSession::where('id_guru_aktual', $guruA->id_guru)->firstOrFail();
        $sessionB = KbmSession::where('id_guru_aktual', $guruB->id_guru)->firstOrFail();
        $this->assertNotEquals($sessionA->id, $sessionB->id);

        // 5. Guru B can access Guru A's session assignments (/guru/sesi-kbm/{id}/tugas) without 403
        $this->actingAs($userB)->get("/guru/sesi-kbm/{$sessionA->id}/tugas")->assertOk();

        // 6. Bank Soal form lists mapel from ClassSubject & LiveExam tpList returns global TPs
        $this->actingAs($userB)->get('/guru/bank-soal/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('mapelList', 1));

        $this->actingAs($userB)->getJson("/guru/live-exam/tp-list?id_kbm_session={$sessionB->id}")
            ->assertOk()
            ->assertJsonCount(2, 'tps');

        // 7. Guru B can save Report Card draft via simpanRaporMapel without 403
        $student = Student::firstOrFail();
        $this->actingAs($userB)->post('/guru/nilai-akhir/rapor', [
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'submit_action' => 'DRAFT',
            'records' => [[
                'id_siswa' => $student->id_siswa,
                'deskripsi_capaian' => 'Menunjukkan penguasaan yang baik.',
            ]],
        ])->assertRedirect();

        // 8. Handover from Guru A to Guru B (already in class_subjects) does not throw Duplicate entry SQL error
        $this->actingAs($admin)->post('/admin/kurikulum-kelas/handover', [
            'id_class_subject' => $csA->id_class_subject,
            'id_guru_baru' => $guruB->id_guru,
            'tanggal_efektif' => '2026-12-16',
            'alasan' => 'Mutasi internal',
            'handover_cp_tp' => true,
        ])->assertRedirect();
    }
}
