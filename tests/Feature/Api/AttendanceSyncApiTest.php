<?php

namespace Tests\Feature\Api;

use App\Models\Clas;
use App\Models\Student;
use App\Models\StudentDailyAttendance;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceSyncApiTest extends TestCase
{
    use RefreshDatabase;

    private string $apiToken = 'test-secret-token-jakarta';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.sitab.key', $this->apiToken);
        config()->set('services.sitab.branch', 'JAKARTA');
    }

    public function test_endpoints_reject_missing_or_invalid_bearer_token(): void
    {
        $this->getJson('/api/v1/master-attendance')->assertStatus(401);
        $this->getJson('/api/v1/master-attendance', [
            'Authorization' => 'Bearer wrong-token',
        ])->assertStatus(401);

        $this->postJson('/api/v1/sync-attendance', [
            'branch'  => 'JAKARTA',
            'records' => [],
        ])->assertStatus(401);
    }

    public function test_master_attendance_returns_active_classes_teachers_and_students(): void
    {
        $teacher = Teacher::create([
            'nama_guru' => 'Budi Santoso, S.Kom',
            'kode_guru' => '101',
            'no_wa'     => '081234567890',
            'is_active' => true,
        ]);

        $class = Clas::create([
            'nama_kelas'        => 'X TKJ 1',
            'shift_operasional' => 'PAGI',
            'tingkat'           => 'X',
            'jurusan'           => 'TKJ',
            'id_guru_wali'      => $teacher->id_guru,
            'is_active'         => true,
        ]);

        Student::create([
            'nis'          => '2026001',
            'nisn'         => '0091112221',
            'nama_siswa'   => 'Ahmad Fauzi',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'AKTIF',
        ]);

        Student::create([
            'nis'          => '2026002',
            'nisn'         => '0091112222',
            'nama_siswa'   => 'Siswa Keluar',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'PINDAH',
        ]);

        $response = $this->withToken($this->apiToken)
            ->getJson('/api/v1/master-attendance');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'SUCCESS')
            ->assertJsonPath('branch', 'JAKARTA')
            ->assertJsonCount(1, 'classes')
            ->assertJsonCount(1, 'teachers')
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.nis', '2026001')
            ->assertJsonPath('students.0.nama_kelas', 'X TKJ 1');
    }

    public function test_sync_attendance_rejects_mismatched_branch(): void
    {
        $response = $this->withToken($this->apiToken)
            ->postJson('/api/v1/sync-attendance', [
                'branch'  => 'BEKASI',
                'records' => [
                    [
                        'nis'     => '2026001',
                        'tanggal' => '2026-12-29',
                        'status'  => 'H',
                    ],
                ],
            ]);

        $response->assertStatus(403)
            ->assertJsonPath('status', 'ERROR');
    }

    public function test_sync_attendance_matches_nis_nisn_and_name_maps_status_and_reports_unmatched(): void
    {
        $class = Clas::create([
            'nama_kelas'        => 'XI TKJ 2',
            'shift_operasional' => 'PAGI',
            'tingkat'           => 'XI',
            'jurusan'           => 'TKJ',
            'is_active'         => true,
        ]);

        $s1 = Student::create([
            'nis'          => '2025001',
            'nisn'         => '0080000001',
            'nama_siswa'   => 'Siti Aminah',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'AKTIF',
        ]);

        $s2 = Student::create([
            'nis'          => '2025002',
            'nisn'         => '0080000002',
            'nama_siswa'   => 'Rizky Pratama',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'AKTIF',
        ]);

        $s3 = Student::create([
            'nis'          => '2025003',
            'nisn'         => null,
            'nama_siswa'   => 'Dewi Lestari',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'AKTIF',
        ]);

        $response = $this->withToken($this->apiToken)
            ->postJson('/api/v1/sync-attendance', [
                'branch'  => 'JAKARTA',
                'records' => [
                    [
                        'nis'              => '2025001',
                        'tanggal'          => '2026-12-29',
                        'status'           => 'H',
                        'recorded_by_role' => 'WALI_KELAS',
                    ],
                    [
                        'nisn'             => '0080000002',
                        'tanggal'          => '2026-12-29',
                        'status'           => 'P',
                        'recorded_by_role' => 'WALI_KELAS',
                    ],
                    [
                        'nama_siswa'       => 'Dewi Lestari',
                        'nama_kelas'       => 'XI TKJ 2',
                        'tanggal'          => '2026-12-29',
                        'status'           => 'A',
                        'recorded_by_role' => 'PETUGAS_SISWA',
                    ],
                    [
                        'nis'     => '9999999',
                        'tanggal' => '2026-12-29',
                        'status'  => 'S',
                    ],
                ],
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'SUCCESS')
            ->assertJsonPath('summary.total', 4)
            ->assertJsonPath('summary.synced', 3)
            ->assertJsonPath('summary.unmatched', 1);

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa'        => $s1->id_siswa,
            'tanggal'         => '2026-12-29',
            'status'          => 'HADIR',
            'is_locked_walas' => 1,
        ]);

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa'   => $s2->id_siswa,
            'tanggal'    => '2026-12-29',
            'status'     => 'IZIN',
            'keterangan' => 'PKL',
        ]);

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa'        => $s3->id_siswa,
            'tanggal'         => '2026-12-29',
            'status'          => 'ALPA',
            'is_locked_walas' => 0,
        ]);
    }

    public function test_sync_attendance_respects_is_locked_walas_and_supports_late_update(): void
    {
        $class = Clas::create([
            'nama_kelas'        => 'XII AK 1',
            'shift_operasional' => 'PAGI',
            'tingkat'           => 'XII',
            'jurusan'           => 'AK',
            'is_active'         => true,
        ]);

        $student = Student::create([
            'nis'          => '2024001',
            'nisn'         => '0070000001',
            'nama_siswa'   => 'Andi Wijaya',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'AKTIF',
        ]);

        StudentDailyAttendance::create([
            'id_siswa'         => $student->id_siswa,
            'id_kelas'         => $class->id_kelas,
            'tanggal'          => '2026-12-29',
            'status'           => 'HADIR',
            'recorded_by_role' => 'WALI_KELAS',
            'is_locked_walas'  => true,
        ]);

        // 1. Push dari PETUGAS_SISWA tidak boleh menimpa record yang sudah dikunci Walas
        $res1 = $this->withToken($this->apiToken)
            ->postJson('/api/v1/sync-attendance', [
                'branch'  => 'JAKARTA',
                'records' => [
                    [
                        'nis'              => '2024001',
                        'tanggal'          => '2026-12-29',
                        'status'           => 'A',
                        'recorded_by_role' => 'PETUGAS_SISWA',
                    ],
                ],
            ]);

        $res1->assertStatus(200)
            ->assertJsonPath('summary.synced', 0)
            ->assertJsonPath('summary.skipped_locked', 1);

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa' => $student->id_siswa,
            'tanggal'  => '2026-12-29',
            'status'   => 'HADIR',
        ]);

        // 2. Push keterlambatan dari PIKET memperbarui is_terlambat & waktu_datang tanpa merusak status HADIR
        $res2 = $this->withToken($this->apiToken)
            ->postJson('/api/v1/sync-attendance', [
                'branch'  => 'JAKARTA',
                'records' => [
                    [
                        'nis'              => '2024001',
                        'tanggal'          => '2026-12-29',
                        'is_terlambat'     => true,
                        'waktu_datang'     => '07:20',
                        'keterangan'       => 'Ban bocor',
                        'recorded_by_role' => 'PIKET',
                    ],
                ],
            ]);

        $res2->assertStatus(200)
            ->assertJsonPath('summary.synced', 1);

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa'     => $student->id_siswa,
            'tanggal'      => '2026-12-29',
            'status'       => 'HADIR',
            'is_terlambat' => 1,
            'waktu_datang' => '07:20:00',
        ]);
    }
}
