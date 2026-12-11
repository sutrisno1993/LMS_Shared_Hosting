<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\KbmSession;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DualModeTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        return User::create([
            'name' => 'Admin DualMode',
            'email' => 'admin_dm_' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'ADMIN',
        ]);
    }

    private function createTeacherWithUser(string $name): array
    {
        $teacher = Teacher::create([
            'nama_guru' => $name,
            'source' => 'MANUAL',
            'is_active' => true,
        ]);

        $user = User::create([
            'name' => $name,
            'email' => 'guru_dm_' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'TEACHER',
            'id_guru' => $teacher->id_guru,
        ]);

        return [$teacher, $user];
    }

    public function test_simple_mode_strict_guru_utama_max_once_per_day_and_active_counting(): void
    {
        $admin = $this->createAdmin();

        // 1. Aktifkan Mode Sederhana dari UI Admin
        $this->actingAs($admin)->post('/admin/kurikulum-setting/mode', [
            'operation_mode' => 'SIMPLE',
        ])->assertRedirect();

        $this->assertEquals('SIMPLE', AppSetting::current()->fresh()->operation_mode);

        // 2. Siapkan Guru Utama, Guru Lain, Kelas, Siswa, Mapel, & Alokasi 4 JP
        [$guruUtama, $userUtama] = $this->createTeacherWithUser('Guru Utama Simple');
        [$guruLain, $userLain] = $this->createTeacherWithUser('Guru Lain Simple');

        $kelas = Clas::create([
            'nama_kelas' => 'X SIMPLE ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'source' => 'MANUAL',
        ]);

        $student = Student::create([
            'nis' => 'SMP' . rand(10000, 99999),
            'nisn' => '0088' . rand(100000, 999999),
            'nama_siswa' => 'Siswa Simple Mode',
            'id_kelas' => $kelas->id_kelas,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Mapel Simple ' . uniqid(),
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'source' => 'MANUAL',
        ]);

        $cs = ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guruUtama->id_guru,
            'source' => 'MANUAL',
        ]);

        // 3. Guru Lain (bukan Guru Utama) DITOLAK (403) saat coba buka kelas
        $this->actingAs($userLain)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $cs->id_class_subject,
        ])->assertStatus(403);

        // 4. Guru Utama membuka kelas -> langsung AKTIF, jumlah_jp = 4, tanggal = hari ini
        $resp = $this->actingAs($userUtama)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $cs->id_class_subject,
        ]);

        $session = KbmSession::where('id_kelas', $kelas->id_kelas)
            ->where('id_mapel', $mapel->id_mapel)
            ->where('tanggal', Carbon::today()->toDateString())
            ->firstOrFail();

        $resp->assertRedirect("/guru/sesi-kbm/{$session->id}");
        $this->assertEquals('AKTIF', $session->status_sesi);
        $this->assertEquals('HADIR', $session->status_guru);
        $this->assertEquals(4, $session->jumlah_jp);
        $this->assertEquals('SIMPLE', $session->mode_sesi);

        // Presensi siswa diinisialisasi otomatis
        $this->assertDatabaseHas('student_attendances', [
            'id_kbm_session' => $session->id,
            'id_siswa' => $student->id_siswa,
            'status' => 'HADIR',
        ]);

        // 5. Saat status masih AKTIF, sudah dihitung 1x mengajar (4 JP) di Laporan Performa Admin
        $this->actingAs($admin)->get('/admin/laporan-performa?semester=' . (now()->month >= 7 ? 'GANJIL' : 'GENAP') . '&year=' . now()->year)
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('operationMode', 'SIMPLE')
                ->where('laporanGuru', function ($rows) use ($guruUtama) {
                    $row = collect($rows)->firstWhere('id_guru', $guruUtama->id_guru);
                    return $row
                        && $row['realisasi_pertemuan'] === 1
                        && $row['realisasi_jp'] === 4
                        && $row['target_jp_mingguan'] === 4;
                })
            );

        // 6. Tutup sesi jadi SELESAI, lalu coba buka sesi ke-2 di hari yang sama -> HARUS DITOLAK
        $this->actingAs($userUtama)->post("/guru/sesi-kbm/{$session->id}/selesai")->assertRedirect();
        $this->assertEquals('SELESAI', $session->fresh()->status_sesi);

        $this->actingAs($userUtama)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $cs->id_class_subject,
        ])->assertSessionHas('error');

        $this->assertEquals(1, KbmSession::where('id_kelas', $kelas->id_kelas)
            ->where('id_mapel', $mapel->id_mapel)
            ->where('tanggal', Carbon::today()->toDateString())
            ->count());
    }

    public function test_admin_can_open_substitute_session_and_day_rollover_closes_sessions(): void
    {
        $admin = $this->createAdmin();
        AppSetting::current()->update(['operation_mode' => 'SIMPLE']);

        [$guruUtama] = $this->createTeacherWithUser('Guru Utama Sakit');
        [$guruPengganti] = $this->createTeacherWithUser('Guru Pengganti Inval');

        $kelas = Clas::create([
            'nama_kelas' => 'XI INVAL ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'source' => 'MANUAL',
        ]);

        $student = Student::create([
            'nis' => 'INV' . rand(10000, 99999),
            'nisn' => '0077' . rand(100000, 999999),
            'nama_siswa' => 'Siswa Inval',
            'id_kelas' => $kelas->id_kelas,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Mapel Inval ' . uniqid(),
            'kategori_mapel' => 'Umum',
            'kkm' => 75,
            'source' => 'MANUAL',
        ]);

        $cs = ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 3,
            'id_guru_mutlak' => $guruUtama->id_guru,
            'source' => 'MANUAL',
        ]);

        // 1. Admin membuka sesi atas nama Guru Pengganti
        $this->actingAs($admin)->post('/admin/kbm/open-substitute', [
            'id_class_subject' => $cs->id_class_subject,
            'id_guru_pengganti' => $guruPengganti->id_guru,
            'materi_log' => 'Inval Guru Sakit',
        ])->assertRedirect();

        $invalSession = KbmSession::where('id_kelas', $kelas->id_kelas)
            ->where('id_mapel', $mapel->id_mapel)
            ->firstOrFail();

        $this->assertEquals($guruPengganti->id_guru, $invalSession->id_guru_aktual);
        $this->assertEquals($guruUtama->id_guru, $invalSession->id_guru_terjadwal);
        $this->assertEquals(3, $invalSession->jumlah_jp);

        // 2. Simulasi Pergantian Hari (Sesi Kemarin yang Lupa Diklik Selesai):
        // A. Sesi kemarin yang SUDAH simpan absensi -> ditutup SELESAI & tetap dihitung (HADIR)
        $yesterdaySaved = KbmSession::create([
            'tanggal' => Carbon::yesterday()->toDateString(),
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'jam_ke' => null,
            'jumlah_jp' => 3,
            'mode_sesi' => 'SIMPLE',
            'id_guru_terjadwal' => $guruUtama->id_guru,
            'id_guru_aktual' => $guruUtama->id_guru,
            'status_sesi' => 'AKTIF',
            'status_guru' => 'HADIR',
        ]);
        StudentAttendance::create([
            'id_kbm_session' => $yesterdaySaved->id,
            'id_siswa' => $student->id_siswa,
            'status' => 'HADIR',
            'metode' => 'MANUAL_GURU',
        ]);

        // B. Sesi kemarin yang BELUM simpan absensi (masih SYSTEM) -> ditutup KOSONG & tidak dihitung
        $kelas2 = Clas::create([
            'nama_kelas' => 'XI UNSAVED ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'source' => 'MANUAL',
        ]);
        $yesterdayUnsaved = KbmSession::create([
            'tanggal' => Carbon::yesterday()->toDateString(),
            'id_kelas' => $kelas2->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'jam_ke' => null,
            'jumlah_jp' => 2,
            'mode_sesi' => 'SIMPLE',
            'id_guru_terjadwal' => $guruUtama->id_guru,
            'id_guru_aktual' => $guruUtama->id_guru,
            'status_sesi' => 'AKTIF',
            'status_guru' => 'HADIR',
        ]);
        StudentAttendance::create([
            'id_kbm_session' => $yesterdayUnsaved->id,
            'id_siswa' => $student->id_siswa,
            'status' => 'HADIR',
            'metode' => 'SYSTEM',
        ]);

        // Trigger middleware EnsureDailyKbmGenerated lewat request ke /admin/dashboard
        $this->actingAs($admin)->get('/admin/dashboard')->assertStatus(200);

        $this->assertEquals('SELESAI', $yesterdaySaved->fresh()->status_sesi);
        $this->assertEquals('HADIR', $yesterdaySaved->fresh()->status_guru);

        $this->assertEquals('KOSONG', $yesterdayUnsaved->fresh()->status_sesi);
        $this->assertEquals('PENDING', $yesterdayUnsaved->fresh()->status_guru);
    }

    public function test_sync_teacher_allocations_assigns_and_removes_classes_for_teacher_subject(): void
    {
        $admin = $this->createAdmin();
        [$guru] = $this->createTeacherWithUser('Guru Alokasi Multi Kelas');

        $mapel = Subject::create([
            'nama_mapel' => 'Mapel Multi ' . uniqid(),
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'source' => 'MANUAL',
        ]);

        $k1 = Clas::create(['nama_kelas' => 'X MULTI 1 ' . uniqid(), 'shift_operasional' => 'PAGI', 'source' => 'MANUAL']);
        $k2 = Clas::create(['nama_kelas' => 'X MULTI 2 ' . uniqid(), 'shift_operasional' => 'PAGI', 'source' => 'MANUAL']);
        $k3 = Clas::create(['nama_kelas' => 'X MULTI 3 ' . uniqid(), 'shift_operasional' => 'PAGI', 'source' => 'MANUAL']);

        // 1. Centang 3 kelas sekaligus untuk Guru -> Mapel (4 JP)
        $this->actingAs($admin)->post('/admin/kurikulum-kelas/sync-teacher', [
            'id_guru' => $guru->id_guru,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 4,
            'kelas_ids' => [$k1->id_kelas, $k2->id_kelas, $k3->id_kelas],
        ])->assertRedirect();

        $this->assertEquals(3, ClassSubject::where('id_guru_mutlak', $guru->id_guru)->where('id_mapel', $mapel->id_mapel)->count());
        $this->assertDatabaseHas('teacher_subjects', ['id_guru' => $guru->id_guru, 'id_mapel' => $mapel->id_mapel]);

        // 2. Uncheck k3 (hanya sisakan k1 & k2)
        $this->actingAs($admin)->post('/admin/kurikulum-kelas/sync-teacher', [
            'id_guru' => $guru->id_guru,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 3,
            'kelas_ids' => [$k1->id_kelas, $k2->id_kelas],
        ])->assertRedirect();

        $this->assertEquals(2, ClassSubject::where('id_guru_mutlak', $guru->id_guru)->where('id_mapel', $mapel->id_mapel)->count());
        $this->assertDatabaseMissing('class_subjects', ['id_kelas' => $k3->id_kelas, 'id_mapel' => $mapel->id_mapel]);
    }
}
