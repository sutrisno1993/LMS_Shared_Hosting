<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumProfile;
use App\Models\JpSchedule;
use App\Models\SchoolGradingConfig;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Timetable;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FlexibleMasterAndSyncTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        return User::create([
            'name' => 'Admin Test',
            'email' => 'admin_test_' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'ADMIN',
        ]);
    }

    public function test_admin_routes_require_admin_role(): void
    {
        $this->get('/admin/guru')->assertRedirect('/login');

        $teacherUser = User::create([
            'name' => 'Teacher Role Test',
            'email' => 'teacher_role_' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'TEACHER',
        ]);

        $this->actingAs($teacherUser)->get('/admin/guru')->assertStatus(403);

        $admin = $this->createAdmin();
        $this->actingAs($admin)->get('/admin/guru')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/kelas')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/mapel')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/kurikulum-kelas')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/timetable')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/kurikulum-setting')->assertStatus(200);
    }

    public function test_standalone_crud_and_many_to_many_teacher_subject(): void
    {
        $admin = $this->createAdmin();

        // 1. Buat 2 Mapel dari UI Admin
        $this->actingAs($admin)->post('/admin/mapel', [
            'nama_mapel' => 'Test Mapel Alpha ' . uniqid(),
            'kategori_mapel' => 'Kejuruan',
            'tingkat' => 'X',
            'jurusan' => 'PPLG',
            'kkm' => 78,
            'is_active' => true,
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/mapel', [
            'nama_mapel' => 'Test Mapel Beta ' . uniqid(),
            'kategori_mapel' => 'Umum',
            'tingkat' => 'X',
            'jurusan' => 'UMUM',
            'kkm' => 75,
            'is_active' => true,
        ])->assertRedirect();

        $mapel1 = Subject::orderByDesc('id_mapel')->skip(1)->first();
        $mapel2 = Subject::orderByDesc('id_mapel')->first();

        // 2. Buat Guru dengan 2 Mapel (M2M dari sisi Guru)
        $this->actingAs($admin)->post('/admin/guru', [
            'nama_guru' => 'Guru Standalone Test',
            'no_wa' => '089999888777',
            'shift_pagi' => true,
            'shift_siang' => false,
            'subject_ids' => [$mapel1->id_mapel, $mapel2->id_mapel],
        ])->assertRedirect();

        $teacher = Teacher::where('nama_guru', 'Guru Standalone Test')->firstOrFail();
        $this->assertEquals('MANUAL', $teacher->source);
        $this->assertCount(2, $teacher->subjects);

        // 3. Tambah Guru ke-2 lalu hubungkan dari sisi Mapel (M2M dari sisi Mapel)
        $teacher2 = Teacher::create([
            'nama_guru' => 'Guru Kedua Test',
            'source' => 'MANUAL',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->put("/admin/mapel/{$mapel1->id_mapel}", [
            'nama_mapel' => $mapel1->nama_mapel,
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 80,
            'teacher_ids' => [$teacher->id_guru, $teacher2->id_guru],
            'is_active' => true,
        ])->assertRedirect();

        $this->assertCount(2, $mapel1->fresh()->teachers);
        $this->assertEquals(80, $mapel1->fresh()->kkm);

        // 4. Buat Kelas + Alokasi Mapel + Timetable + Deteksi Bentrok
        $kelasA = Clas::create([
            'nama_kelas' => 'X TEST A ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'tingkat' => 'X',
            'jurusan' => 'PPLG',
            'source' => 'MANUAL',
        ]);
        $kelasB = Clas::create([
            'nama_kelas' => 'X TEST B ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'tingkat' => 'X',
            'jurusan' => 'PPLG',
            'source' => 'MANUAL',
        ]);

        $this->actingAs($admin)->post('/admin/kurikulum-kelas', [
            'id_kelas' => $kelasA->id_kelas,
            'id_mapel' => $mapel1->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $teacher->id_guru,
        ])->assertRedirect();

        $csA = ClassSubject::where('id_kelas', $kelasA->id_kelas)->where('id_mapel', $mapel1->id_mapel)->firstOrFail();

        $csB = ClassSubject::create([
            'id_kelas' => $kelasB->id_kelas,
            'id_mapel' => $mapel1->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $teacher->id_guru,
            'source' => 'MANUAL',
        ]);

        $this->actingAs($admin)->post('/admin/timetable', [
            'id_class_subject' => $csA->id_class_subject,
            'hari' => 'SENIN',
            'jam_ke' => 1,
            'id_guru' => $teacher->id_guru,
        ])->assertRedirect();

        $this->assertDatabaseHas('timetable', [
            'id_class_subject' => $csA->id_class_subject,
            'hari' => 'SENIN',
            'jam_ke' => 1,
            'source' => 'MANUAL',
        ]);

        // Bentrok di kelas B jam & hari & shift yang sama harus ditolak
        $this->actingAs($admin)->post('/admin/timetable', [
            'id_class_subject' => $csB->id_class_subject,
            'hari' => 'SENIN',
            'jam_ke' => 1,
            'id_guru' => $teacher->id_guru,
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('timetable', [
            'id_class_subject' => $csB->id_class_subject,
            'hari' => 'SENIN',
            'jam_ke' => 1,
        ]);
    }

    public function test_hybrid_sitab_sync_preserves_manual_records_and_enforces_token(): void
    {
        Config::set('services.sitab.key', 'test-secret-key');

        // Tanpa token harus 401
        $this->postJson('/api/v1/sync-all', [])->assertStatus(401);

        // Buat data manual terlebih dahulu
        $manualTeacher = Teacher::create([
            'nama_guru' => 'Guru Manual UI',
            'kode_guru' => 999901,
            'source' => 'MANUAL',
            'is_active' => true,
        ]);
        $manualClass = Clas::create([
            'nama_kelas' => 'X MANUAL UI',
            'shift_operasional' => 'PAGI',
            'source' => 'MANUAL',
            'is_active' => true,
        ]);
        $manualSubject = Subject::create([
            'nama_mapel' => 'Mapel Manual UI',
            'kategori_mapel' => 'Muatan Lokal',
            'kkm' => 75,
            'source' => 'MANUAL',
            'is_active' => true,
        ]);

        // Suntik payload SITAB dengan mode REPLACE_SITAB_ONLY
        $payload = [
            'sync_mode' => 'REPLACE_SITAB_ONLY',
            'teachers' => [
                [
                    'kode_guru' => 888801,
                    'nama_guru' => 'Guru Dari SITAB',
                    'hari_tersedia' => ['SENIN', 'SELASA'],
                    'shift_pagi' => true,
                    'shift_siang' => false,
                ],
            ],
            'classes' => [
                [
                    'nama_kelas' => 'X SITAB TEST',
                    'shift_operasional' => 'PAGI',
                    'tingkat' => 'X',
                    'jurusan' => 'TJKT',
                ],
            ],
            'subjects' => [
                [
                    'nama_mapel' => 'Mapel Dari SITAB',
                    'kategori_mapel' => 'Umum',
                ],
                [
                    'nama_mapel' => 'Mapel Solver SITAB',
                    'kategori_mapel' => 'Kejuruan',
                ],
            ],
            'teacher_subjects' => [
                ['kode_guru' => 888801, 'nama_mapel' => 'Mapel Dari SITAB'],
            ],
            'class_subjects' => [
                ['nama_kelas' => 'X SITAB TEST', 'nama_mapel' => 'Mapel Dari SITAB', 'durasi_jp' => 3, 'kode_guru_mutlak' => 888801],
                // Tanpa kode_guru_mutlak (seperti hasil auto-solver SITAB): harus otomatis terisi dari timetable!
                ['nama_kelas' => 'X SITAB TEST', 'nama_mapel' => 'Mapel Solver SITAB', 'durasi_jp' => 2, 'kode_guru_mutlak' => null],
            ],
            'timetable' => [
                ['nama_kelas' => 'X SITAB TEST', 'nama_mapel' => 'Mapel Dari SITAB', 'hari' => 'SENIN', 'jam_ke' => 2, 'kode_guru' => 888801],
                ['nama_kelas' => 'X SITAB TEST', 'nama_mapel' => 'Mapel Solver SITAB', 'hari' => 'SELASA', 'jam_ke' => 1, 'kode_guru' => 888801],
            ],
        ];

        $this->withHeaders(['Authorization' => 'Bearer test-secret-key'])
            ->postJson('/api/v1/sync-all', $payload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'SUCCESS');

        // Data manual HARUS tetap ada & aktif
        $this->assertTrue($manualTeacher->fresh()->is_active);
        $this->assertTrue($manualClass->fresh()->is_active);
        $this->assertTrue($manualSubject->fresh()->is_active);

        // Data SITAB masuk dengan source = SITAB
        $this->assertDatabaseHas('teachers', ['kode_guru' => 888801, 'source' => 'SITAB', 'is_active' => 1]);
        $this->assertDatabaseHas('classes', ['nama_kelas' => 'X SITAB TEST', 'source' => 'SITAB', 'is_active' => 1]);
        $this->assertDatabaseHas('subjects', ['nama_mapel' => 'Mapel Dari SITAB', 'source' => 'SITAB', 'is_active' => 1]);

        // Mapel tanpa kode_guru_mutlak harus otomatis terisi id_guru_mutlak & teacher_subjects dari timetable solver SITAB
        $sitabTeacher = Teacher::where('kode_guru', 888801)->firstOrFail();
        $solverSubject = Subject::where('nama_mapel', 'Mapel Solver SITAB')->firstOrFail();
        $sitabClass = Clas::where('nama_kelas', 'X SITAB TEST')->firstOrFail();
        $this->assertDatabaseHas('class_subjects', [
            'id_kelas' => $sitabClass->id_kelas,
            'id_mapel' => $solverSubject->id_mapel,
            'id_guru_mutlak' => $sitabTeacher->id_guru,
        ]);
        $this->assertDatabaseHas('teacher_subjects', [
            'id_guru' => $sitabTeacher->id_guru,
            'id_mapel' => $solverSubject->id_mapel,
        ]);

        // Suntik ulang TANPA parameter sync_mode (default = FULL_REPLACE): alokasi lama harus kereset bersih!
        $oldAlloc = ClassSubject::create([
            'id_kelas' => $manualClass->id_kelas,
            'id_mapel' => $manualSubject->id_mapel,
            'durasi_jp' => 5,
            'id_guru_mutlak' => $sitabTeacher->id_guru,
            'source' => 'MANUAL',
        ]);

        $resetPayload = [
            'teachers' => [
                ['kode_guru' => 888801, 'nama_guru' => 'Guru Reset Baru'],
            ],
            'classes' => [
                ['nama_kelas' => 'X RESET BARU', 'shift_operasional' => 'PAGI'],
            ],
            'subjects' => [
                ['nama_mapel' => 'Mapel Reset Baru', 'kategori_mapel' => 'Kejuruan'],
            ],
            'teacher_subjects' => [
                ['kode_guru' => 888801, 'nama_mapel' => 'Mapel Reset Baru'],
            ],
            'class_subjects' => [
                ['nama_kelas' => 'X RESET BARU', 'nama_mapel' => 'Mapel Reset Baru', 'durasi_jp' => 4, 'kode_guru_mutlak' => 888801],
            ],
            'timetable' => [
                ['nama_kelas' => 'X RESET BARU', 'nama_mapel' => 'Mapel Reset Baru', 'hari' => 'SENIN', 'jam_ke' => 1, 'kode_guru' => 888801],
            ],
        ];

        $this->withHeaders(['Authorization' => 'Bearer test-secret-key'])
            ->postJson('/api/v1/sync-all', $resetPayload)
            ->assertStatus(200)
            ->assertJsonPath('summary.mode', 'FULL_REPLACE');

        $this->assertDatabaseMissing('class_subjects', ['id_class_subject' => $oldAlloc->id_class_subject]);
        $this->assertEquals(1, ClassSubject::count());
        $this->assertEquals(1, Timetable::count());
    }

    public function test_curriculum_profile_and_grading_config_can_be_updated_from_ui(): void
    {
        $admin = $this->createAdmin();
        $k13 = CurriculumProfile::where('code', 'K13')->firstOrFail();

        $this->actingAs($admin)->post('/admin/kurikulum-setting/profile', [
            'profile_id' => $k13->id,
            'name' => 'Kurikulum 2013',
            'terminology' => $k13->terminology,
            'semester_labels' => $k13->semester_labels,
        ])->assertRedirect();

        $setting = AppSetting::current()->fresh();
        $this->assertEquals($k13->id, $setting->active_curriculum_id);
        $this->assertTrue($k13->fresh()->is_active);

        // Update bobot Tengah Semester & Akhir Semester
        $this->actingAs($admin)->post('/admin/grade-config', [
            'mid' => ['bobot_absensi' => 10, 'bobot_formatif' => 50, 'bobot_sts' => 40, 'bobot_sas' => 0],
            'end' => ['bobot_absensi' => 10, 'bobot_formatif' => 40, 'bobot_sts' => 20, 'bobot_sas' => 30],
        ])->assertRedirect();

        $endCfg = SchoolGradingConfig::where('tipe_rapor', 'AKHIR_SEMESTER')->firstOrFail();
        $this->assertEquals(30, $endCfg->bobot_sas);
        $this->assertEquals(10, $endCfg->bobot_absensi);
    }

    public function test_bulk_move_students_across_classes(): void
    {
        $admin = $this->createAdmin();

        $kelasAsal = Clas::create([
            'nama_kelas' => 'X ASAL ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'source' => 'MANUAL',
        ]);
        $kelasTujuan = Clas::create([
            'nama_kelas' => 'XI TUJUAN ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'source' => 'MANUAL',
        ]);

        $student = \App\Models\Student::create([
            'nis' => 'TST' . rand(10000, 99999),
            'nisn' => '0099' . rand(100000, 999999),
            'nama_siswa' => 'Siswa Naik Kelas',
            'id_kelas' => $kelasAsal->id_kelas,
        ]);

        $this->actingAs($admin)->post('/admin/siswa/bulk-move', [
            'source_kelas_id' => $kelasAsal->id_kelas,
            'target_kelas_id' => $kelasTujuan->id_kelas,
        ])->assertRedirect();

        $this->assertEquals($kelasTujuan->id_kelas, $student->fresh()->id_kelas);
    }
}
