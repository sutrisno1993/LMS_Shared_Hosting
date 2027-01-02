<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ProductiveCpClaimNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_and_admin_receive_notice_when_productive_teacher_has_not_claimed_cp_in_class(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'operation_mode' => 'SIMPLE',
            'simple_mode' => true,
        ]);

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_cpnotif@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $guru = Teacher::create([
            'nama_guru' => 'Pak Fajar TKJ',
            'kode_guru' => 810,
            'no_wa' => '08123456789',
            'is_active' => true,
        ]);
        $userGuru = User::create([
            'name' => 'Pak Fajar TKJ',
            'email' => 'fajar_tkj@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
        ]);

        $kelas = Clas::create([
            'nama_kelas' => 'X TKJ 2',
            'tingkat' => 'X',
            'jurusan' => 'TJKT',
            'shift_operasional' => 'PAGI',
            'is_active' => true,
        ]);

        $mapelProduktif = Subject::create([
            'nama_mapel' => 'Konsentrasi Keahlian TKJ',
            'kategori_mapel' => 'Produktif',
            'kkm' => 78,
            'is_active' => true,
        ]);

        ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapelProduktif->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru->id_guru,
        ]);

        // 1. Saat master CP semester belum tersedia -> tetap tampil notice (BELUM_ADA_CP_MASTER)
        $this->actingAs($userGuru)->get('/guru/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Guru/Dashboard')
                ->has('missingProductiveCpClaims', 1)
                ->where('missingProductiveCpClaims.0.nama_kelas', 'X TKJ 2')
                ->where('missingProductiveCpClaims.0.status_reason', 'BELUM_ADA_CP_MASTER')
            );

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Dashboard')
                ->has('missing_productive_cp_claims', 1)
                ->where('missing_productive_cp_claims.0.nama_guru', 'Pak Fajar TKJ')
                ->where('missing_productive_cp_claims.0.nama_kelas', 'X TKJ 2')
                ->where('missing_productive_cp_claims.0.status_reason', 'BELUM_ADA_CP_MASTER')
            );

        // 2. Setelah CP tersedia, tetapi guru belum mengklaim -> notice berubah menjadi BELUM_AMBIL_CP
        $cp = CurriculumCp::create([
            'id_mapel' => $mapelProduktif->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-TKJ-1',
            'judul_cp' => 'Perencanaan Jaringan',
            'deskripsi_cp' => 'Memahami kebutuhan teknis jaringan',
            'urutan' => 1,
            'is_global' => true,
        ]);
        LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_mapel' => $mapelProduktif->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1.1',
            'deskripsi_tp' => 'Menjelaskan kebutuhan teknis',
            'urutan' => 1,
        ]);

        $this->actingAs($userGuru)->get('/guru/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('missingProductiveCpClaims', 1)
                ->where('missingProductiveCpClaims.0.status_reason', 'BELUM_AMBIL_CP')
                ->where('missingProductiveCpClaims.0.unclaimed_cp_count', 1)
            );

        // 3. Setelah guru mengklaim CP di kelas X TKJ 2 -> notice di Guru & Admin hilang
        $this->actingAs($userGuru)->post("/guru/perangkat-pembelajaran/cp/{$cp->id_cp}/claim", [
            'id_kelas' => $kelas->id_kelas,
        ])->assertRedirect();

        $this->actingAs($userGuru)->get('/guru/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('missingProductiveCpClaims', 0)
            );

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('missing_productive_cp_claims', 0)
            );
    }
}
