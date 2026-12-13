<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AcademicYearAndMasterEnhancementsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_teacher_flags_official_subject_name_and_rapor_leger(): void
    {
        $admin = User::create([
            'name' => 'Admin Master',
            'email' => 'adm_m_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        // 1. Tambah Guru Honorer & Struktural
        $this->actingAs($admin)->post('/admin/guru', [
            'nama_guru' => 'Pak Honorer Struktural',
            'is_honorer' => true,
            'is_struktural' => true,
            'jabatan_struktural' => 'Waka Kurikulum',
            'shift_pagi' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('teachers', [
            'nama_guru' => 'Pak Honorer Struktural',
            'is_honorer' => 1,
            'is_struktural' => 1,
            'jabatan_struktural' => 'Waka Kurikulum',
        ]);

        // 2. Tambah Mapel dengan Nama Resmi Rapor
        $this->actingAs($admin)->post('/admin/mapel', [
            'nama_mapel' => 'PKK_' . uniqid(),
            'nama_resmi_rapor' => 'Produk Kreatif dan Kewirausahaan',
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
        ])->assertRedirect();

        $subject = Subject::where('nama_resmi_rapor', 'Produk Kreatif dan Kewirausahaan')->firstOrFail();

        $kelas = Clas::create([
            'nama_kelas' => 'XI LEGER ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'is_active' => true,
        ]);
        $guru = Teacher::where('nama_guru', 'Pak Honorer Struktural')->firstOrFail();
        ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $subject->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru->id_guru,
        ]);
        Student::create([
            'nis' => 'LG' . rand(1000, 9999),
            'nama_siswa' => 'Siswa Leger',
            'id_kelas' => $kelas->id_kelas,
        ]);

        // 3. Halaman Ekspor Rapor / Leger menampilkan nama_resmi_rapor
        $this->actingAs($admin)->get("/admin/rapor?id_kelas={$kelas->id_kelas}&tipe=SAS")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('tipe', 'SAS')
                ->where('legerSubjects.0.nama_resmi', 'Produk Kreatif dan Kewirausahaan')
            );
    }

    public function test_nis_based_promotion_preview_apply_and_class_history_tracking(): void
    {
        AppSetting::current()->update(['academic_year' => '2026/2027']);

        $admin = User::create([
            'name' => 'Admin TA',
            'email' => 'adm_ta_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $kelasX = Clas::create(['nama_kelas' => 'X TKJ 1 ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $kelasXI = Clas::create(['nama_kelas' => 'XI TKJ 3 ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $kelasXII = Clas::create(['nama_kelas' => 'XII TKJ 1 ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);

        $sNaik = Student::create(['nis' => '23321_' . uniqid(), 'nama_siswa' => 'Siswa Naik', 'id_kelas' => $kelasX->id_kelas]);
        $sLulus = Student::create(['nis' => '76898_' . uniqid(), 'nama_siswa' => 'Siswa Lulus', 'id_kelas' => $kelasXII->id_kelas]);

        // 1. Preview (Dry-Run)
        $previewRes = $this->actingAs($admin)->postJson('/admin/tahun-ajaran/promotion-preview', [
            'rows' => [
                ['nis' => $sNaik->nis, 'kelas_status' => $kelasXI->nama_kelas],
                ['nis' => $sLulus->nis, 'kelas_status' => 'LULUS'],
            ],
        ])->assertStatus(200);

        $previewRes->assertJsonPath('summary.naik_kelas', 1);
        $previewRes->assertJsonPath('summary.lulus', 1);
        $previewRes->assertJsonPath('summary.error_count', 0);

        // 2. Apply Promotion
        $this->actingAs($admin)->post('/admin/tahun-ajaran/promotion-apply', [
            'rows' => [
                ['nis' => $sNaik->nis, 'kelas_status' => $kelasXI->nama_kelas],
                ['nis' => $sLulus->nis, 'kelas_status' => 'LULUS'],
            ],
            'new_academic_year' => '2027/2028',
        ])->assertSessionHas('success');

        // Verifikasi perpindahan kelas & status lulus
        $this->assertEquals($kelasXI->id_kelas, $sNaik->fresh()->id_kelas);
        $this->assertEquals('LULUS', Student::withoutGlobalScope('active')->find($sLulus->id_siswa)->status_siswa);

        // Verifikasi riwayat kelas lama tercatat di student_class_histories
        $this->assertDatabaseHas('student_class_histories', [
            'id_siswa' => $sNaik->id_siswa,
            'id_kelas' => $kelasX->id_kelas,
            'academic_year' => '2026/2027',
            'status' => 'NAIK_KELAS',
        ]);
        $this->assertDatabaseHas('student_class_histories', [
            'id_siswa' => $sLulus->id_siswa,
            'id_kelas' => $kelasXII->id_kelas,
            'academic_year' => '2026/2027',
            'status' => 'LULUS',
        ]);

        $this->assertEquals('2027/2028', AppSetting::current()->fresh()->academic_year);
    }
}
