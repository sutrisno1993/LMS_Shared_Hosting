<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CpTpAuditLog;
use App\Models\CurriculumCp;
use App\Models\KbmSession;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class TeacherCpAuditAndPermissionTest extends TestCase
{
    use RefreshDatabase;

    private function makeTeacher(string $name, int $kode): array
    {
        $teacher = Teacher::create(['nama_guru' => $name, 'kode_guru' => $kode, 'is_active' => true]);
        $user = User::create([
            'name' => $name,
            'email' => "guru_{$kode}_" . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $teacher->id_guru,
        ]);
        return [$teacher, $user];
    }

    public function test_locked_own_only_and_collaborative_modes_with_audit_trail(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'allow_global_cp_tp_edit' => false,
            'guru_cp_edit_mode' => 'LOCKED',
        ]);

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_cp_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        [$guruA, $userA] = $this->makeTeacher('Guru Alpha', 601);
        [$guruB, $userB] = $this->makeTeacher('Guru Beta', 602);

        $kelasA = Clas::create(['nama_kelas' => 'X TKJ 1', 'tingkat' => 'X', 'shift_operasional' => 'PAGI', 'id_guru_wali' => $guruA->id_guru, 'is_active' => true]);
        $kelasB = Clas::create(['nama_kelas' => 'X TKJ 2', 'tingkat' => 'X', 'shift_operasional' => 'PAGI', 'id_guru_wali' => $guruB->id_guru, 'is_active' => true]);
        $mapel = Subject::create(['nama_mapel' => 'Informatika', 'kategori_mapel' => 'Umum', 'kkm' => 75, 'is_active' => true]);

        ClassSubject::create(['id_kelas' => $kelasA->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guruA->id_guru]);
        ClassSubject::create(['id_kelas' => $kelasB->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guruB->id_guru]);

        // Admin buat 1 CP global sekolah
        $this->actingAs($admin)->post('/admin/perangkat-pembelajaran/cp', [
            'id_mapel' => $mapel->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'fase' => 'E',
            'elemen' => 'Berpikir Komputasional',
            'kode_cp' => 'CP-ADMIN',
            'deskripsi_cp' => 'CP baku sekolah',
        ])->assertRedirect();

        $cpAdmin = CurriculumCp::where('kode_cp', 'CP-ADMIN')->firstOrFail();

        // 1) Mode LOCKED: guru tidak bisa menambah atau mengubah CP
        $this->actingAs($userA)->post('/guru/perangkat-pembelajaran/cp', [
            'id_mapel' => $mapel->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-GAGAL',
            'elemen' => 'Test',
            'deskripsi_cp' => 'Harus ditolak',
        ])->assertStatus(403);

        // 2) Admin ubah ke OWN_ONLY (Guru Boleh Tambah & Edit Milik Sendiri - Privat)
        $this->actingAs($admin)->post('/admin/kurikulum-setting/mode', [
            'guru_cp_edit_mode' => 'OWN_ONLY',
        ])->assertRedirect();

        $this->assertEquals('OWN_ONLY', AppSetting::current()->fresh()->resolveGuruCpEditMode());

        // Guru A menambah Elemen CP baru -> tersimpan privat (is_global=false)
        $this->actingAs($userA)->post('/guru/perangkat-pembelajaran/cp', [
            'id_mapel' => $mapel->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'fase' => 'E',
            'elemen' => 'Algoritma Lanjutan',
            'kode_cp' => 'CP-PRIV-A',
            'deskripsi_cp' => 'Versi awal Guru Alpha',
        ])->assertRedirect();

        $cpPrivA = CurriculumCp::where('kode_cp', 'CP-PRIV-A')->firstOrFail();
        $this->assertFalse((bool) $cpPrivA->is_global);
        $this->assertEquals($guruA->id_guru, (int) $cpPrivA->id_guru);

        // Guru B tidak melihat CP privat milik Guru A di halamannya & ditolak mengubahnya maupun CP Admin
        $this->actingAs($userB)
            ->get("/guru/perangkat-pembelajaran?id_mapel={$mapel->id_mapel}&id_kelas={$kelasB->id_kelas}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('canAddCp', true)
                ->where('guruCpEditMode', 'OWN_ONLY')
                ->has('cps', 1)
                ->where('cps.0.kode_cp', 'CP-ADMIN')
            );

        $this->actingAs($userB)->put("/guru/perangkat-pembelajaran/cp/{$cpPrivA->id_cp}", [
            'elemen' => 'Hack',
            'kode_cp' => 'CP-PRIV-A',
            'deskripsi_cp' => 'Coba ubah milik Guru Alpha',
        ])->assertStatus(403);

        $this->actingAs($userA)->put("/guru/perangkat-pembelajaran/cp/{$cpAdmin->id_cp}", [
            'elemen' => 'Ubah Admin',
            'kode_cp' => 'CP-ADMIN',
            'deskripsi_cp' => 'Tidak boleh di mode OWN_ONLY',
        ])->assertStatus(403);

        // Guru A boleh mengedit CP buatannya sendiri walaupun sudah dipakai sesi KBM, tapi tidak bisa menghapusnya
        KbmSession::create([
            'tanggal' => now()->toDateString(),
            'id_kelas' => $kelasA->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'jam_ke' => 1,
            'jumlah_jp' => 2,
            'mode_sesi' => 'SIMPLE',
            'id_guru_terjadwal' => $guruA->id_guru,
            'id_guru_aktual' => $guruA->id_guru,
            'id_cp' => $cpPrivA->id_cp,
            'status_sesi' => 'AKTIF',
        ]);

        $this->actingAs($userA)->put("/guru/perangkat-pembelajaran/cp/{$cpPrivA->id_cp}", [
            'elemen' => 'Algoritma Lanjutan',
            'kode_cp' => 'CP-PRIV-A',
            'deskripsi_cp' => 'Versi revisi Guru Alpha',
        ])->assertRedirect();
        $this->assertEquals('Versi revisi Guru Alpha', $cpPrivA->fresh()->deskripsi_cp);

        $this->actingAs($userA)->delete("/guru/perangkat-pembelajaran/cp/{$cpPrivA->id_cp}")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('curriculum_cps', ['id_cp' => $cpPrivA->id_cp]);

        // 3) Admin ubah ke COLLABORATIVE -> Guru B boleh mengedit CP bersama & tercatat nama pengubahnya
        $this->actingAs($admin)->post('/admin/kurikulum-setting/mode', [
            'guru_cp_edit_mode' => 'COLLABORATIVE',
        ])->assertRedirect();

        $this->actingAs($userA)->post('/guru/perangkat-pembelajaran/cp', [
            'id_mapel' => $mapel->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'fase' => 'E',
            'elemen' => 'Kolaborasi Tim',
            'kode_cp' => 'CP-TEAM-1',
            'deskripsi_cp' => 'Draft awal Alpha',
        ])->assertRedirect();

        $cpTeam = CurriculumCp::where('kode_cp', 'CP-TEAM-1')->firstOrFail();
        $this->assertTrue((bool) $cpTeam->is_global);

        $this->actingAs($userB)->put("/guru/perangkat-pembelajaran/cp/{$cpTeam->id_cp}", [
            'elemen' => 'Kolaborasi Tim',
            'kode_cp' => 'CP-TEAM-1',
            'deskripsi_cp' => 'Disempurnakan oleh Guru Beta',
        ])->assertRedirect();

        $cpTeam->refresh();
        $this->assertEquals($guruB->id_guru, (int) $cpTeam->updated_by);

        $this->assertTrue(CpTpAuditLog::where('entity_type', 'CP')->where('entity_id', $cpTeam->id_cp)->where('action', 'CREATE')->where('actor_name', 'Guru Alpha')->exists());
        $this->assertTrue(CpTpAuditLog::where('entity_type', 'CP')->where('entity_id', $cpTeam->id_cp)->where('action', 'UPDATE')->where('actor_name', 'Guru Beta')->exists());

        // Verifikasi tampilan Admin Perangkat menerima creator_name, last_editor_name, & auditLogs
        $this->actingAs($admin)
            ->get("/admin/perangkat-pembelajaran?id_mapel={$mapel->id_mapel}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('cps.2.kode_cp', 'CP-TEAM-1')
                ->where('cps.2.creator_name', 'Guru Alpha')
                ->where('cps.2.last_editor_name', 'Guru Beta')
                ->where('auditLogs.0.action', 'UPDATE')
                ->where('auditLogs.0.actor_name', 'Guru Beta')
            );
    }
}
