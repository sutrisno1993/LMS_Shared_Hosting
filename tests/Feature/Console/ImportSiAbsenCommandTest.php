<?php

namespace Tests\Feature\Console;

use App\Models\Clas;
use App\Models\Student;
use App\Models\StudentDailyAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ImportSiAbsenCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $tempSqlPath;

    protected function setUp(): void
    {
        parent::setUp();
        $dir = storage_path('app/imports');
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
        $this->tempSqlPath = $dir . DIRECTORY_SEPARATOR . 'siabsen_bekasi_test.sql';
    }

    protected function tearDown(): void
    {
        @unlink($this->tempSqlPath);
        @unlink(storage_path('app/imports/unmatched_bekasi.csv'));
        parent::tearDown();
    }

    public function test_dry_run_does_not_write_to_db_and_generates_unmatched_csv(): void
    {
        $class = Clas::create([
            'nama_kelas'        => 'X TKJ 1',
            'shift_operasional' => 'PAGI',
            'tingkat'           => 'X',
            'jurusan'           => 'TKJ',
            'is_active'         => true,
        ]);

        Student::create([
            'nis'          => '2026001',
            'nisn'         => '0090001111',
            'nama_siswa'   => 'Ahmad Rafa',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'AKTIF',
        ]);

        $sql = <<<'SQL'
INSERT INTO `kelas` (`id`, `nama_kelas`) VALUES (10, 'X TKJ 1');
INSERT INTO `siswa` (`id`, `nis`, `nisn`, `nama_siswa`, `kelas_id`, `status`) VALUES
(101, NULL, '0090001111', 'Ahmad Rafa', 10, 'Aktif'),
(102, NULL, '0099999999', 'Siswa Tidak Ada', 10, 'Aktif');
INSERT INTO `absensi` (`id`, `siswa_id`, `tanggal`, `status`, `keterangan`) VALUES
(1, 101, '2026-10-05', 'H', NULL),
(2, 102, '2026-10-05', 'A', NULL);
SQL;
        file_put_contents($this->tempSqlPath, $sql);

        $this->artisan('lms:import-siabsen', [
            'file'      => $this->tempSqlPath,
            '--branch'  => 'bekasi',
            '--dry-run' => true,
        ])->assertExitCode(0);

        // Dry-run tidak menulis ke DB
        $this->assertSame(0, StudentDailyAttendance::count());

        // CSV unmatched dibuat dan berisi siswa yang tidak cocok
        $csvPath = storage_path('app/imports/unmatched_bekasi.csv');
        $this->assertFileExists($csvPath);
        $csvContent = file_get_contents($csvPath);
        $this->assertStringContainsString('Siswa Tidak Ada', $csvContent);
        $this->assertStringNotContainsString('Ahmad Rafa', $csvContent);
    }

    public function test_live_import_inserts_attendance_and_late_records(): void
    {
        $class = Clas::create([
            'nama_kelas'        => 'XI TKJ 1',
            'shift_operasional' => 'PAGI',
            'tingkat'           => 'XI',
            'jurusan'           => 'TKJ',
            'is_active'         => true,
        ]);

        $s1 = Student::create([
            'nis'          => '2025010',
            'nisn'         => '0080001110',
            'nama_siswa'   => 'Budi Santoso',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'AKTIF',
        ]);

        $s2 = Student::create([
            'nis'          => '2025011',
            'nisn'         => null,
            'nama_siswa'   => 'Citra Dewi',
            'id_kelas'     => $class->id_kelas,
            'status_siswa' => 'AKTIF',
        ]);

        $sql = <<<'SQL'
INSERT INTO `kelas` (`id`, `nama_kelas`) VALUES (20, 'XI TKJ 1');
INSERT INTO `siswa` (`id`, `nisn`, `nama_siswa`, `kelas_id`, `status`) VALUES
(201, '0080001110', 'Budi Santoso', 20, 'Aktif'),
(202, '0000000000', 'Citra Dewi', 20, 'Aktif');
INSERT INTO `absensi` (`id`, `siswa_id`, `tanggal`, `status`, `keterangan`) VALUES
(1, 201, '2026-10-06', 'H', NULL),
(2, 202, '2026-10-06', 'P', NULL);
INSERT INTO `keterlambatan_siswa` (`id`, `siswa_id`, `tanggal`, `jam_masuk`, `alasan`) VALUES
(1, 201, '2026-10-06', '07:25', 'Macet hujan');
SQL;
        file_put_contents($this->tempSqlPath, $sql);

        $this->artisan('lms:import-siabsen', [
            'file'     => $this->tempSqlPath,
            '--branch' => 'bekasi',
        ])->assertExitCode(0);

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa'     => $s1->id_siswa,
            'tanggal'      => '2026-10-06',
            'status'       => 'HADIR',
            'is_terlambat' => 1,
            'waktu_datang' => '07:25:00',
            'keterangan'   => 'Macet hujan',
        ]);

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa'   => $s2->id_siswa,
            'tanggal'    => '2026-10-06',
            'status'     => 'IZIN',
            'keterangan' => 'PKL',
        ]);
    }
}
