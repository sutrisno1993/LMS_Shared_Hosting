<?php

namespace Tests\Feature;

use App\Http\Controllers\DevTimeController;
use App\Models\Clas;
use App\Models\Student;
use App\Models\StudentDailyAttendance;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClearRunningDataTest extends TestCase
{
    use DatabaseTransactions;

    private function makeRequest(array $data): Request
    {
        $request = Request::create('/dev/clear-running-data', 'POST', $data);
        $request->setLaravelSession($this->app['session.store']);

        return $request;
    }

    public function test_clear_running_data_is_blocked_outside_development(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(HttpException::class);
        app(DevTimeController::class)->clearRunningData($this->makeRequest([
            'groups' => ['ABSENSI_KBM'],
            'confirm' => 'HAPUS',
        ]));
    }

    public function test_clear_running_data_deletes_transactional_rows_but_keeps_master_data(): void
    {
        $this->app['env'] = 'local';

        $walas = Teacher::create(['nama_guru' => 'Guru Master', 'shift_pagi' => true, 'is_active' => true]);
        $kelas = Clas::create([
            'nama_kelas' => 'X CLEAR ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $walas->id_guru,
            'is_active' => true,
        ]);
        $siswa = Student::create(['nis' => 'CLR' . rand(1000, 9999), 'nama_siswa' => 'Siswa Clear', 'id_kelas' => $kelas->id_kelas]);

        StudentDailyAttendance::create([
            'id_siswa' => $siswa->id_siswa,
            'id_kelas' => $kelas->id_kelas,
            'tanggal' => now()->toDateString(),
            'status' => 'ALPA',
            'recorded_by_role' => 'GURU',
        ]);

        // Tanpa konfirmasi "HAPUS" -> validasi gagal, data aman
        try {
            app(DevTimeController::class)->clearRunningData($this->makeRequest([
                'groups' => ['ABSENSI_KBM'],
                'confirm' => 'ya',
            ]));
            $this->fail('Seharusnya gagal validasi konfirmasi.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('confirm', $e->errors());
        }
        $this->assertDatabaseHas('student_daily_attendances', ['id_siswa' => $siswa->id_siswa]);

        // Dengan konfirmasi -> absensi dibersihkan, master (siswa, kelas, guru) tetap ada
        app(DevTimeController::class)->clearRunningData($this->makeRequest([
            'groups' => ['ABSENSI_KBM'],
            'confirm' => 'HAPUS',
        ]));

        $this->assertDatabaseMissing('student_daily_attendances', ['id_siswa' => $siswa->id_siswa]);
        $this->assertDatabaseHas('students', ['id_siswa' => $siswa->id_siswa]);
        $this->assertDatabaseHas('classes', ['id_kelas' => $kelas->id_kelas]);
        $this->assertDatabaseHas('teachers', ['id_guru' => $walas->id_guru]);
    }
}
