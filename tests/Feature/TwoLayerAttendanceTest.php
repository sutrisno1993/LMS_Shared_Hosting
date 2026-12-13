<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\AttendanceAnomaly;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\KbmSession;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentDailyAttendance;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TwoLayerAttendanceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_daily_attendance_piket_auto_flip_walas_override_and_bolos_sesi_alert(): void
    {
        AppSetting::current()->update(['operation_mode' => 'SIMPLE']);
        $today = now()->toDateString();
        $days = ['MINGGU', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];
        $hariIni = $days[now()->dayOfWeek];

        $admin = User::create([
            'name' => 'Admin Absen',
            'email' => 'adm_abs_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        // Guru 1 (sekaligus Wali Kelas) & Guru 2 (sekaligus Piket hari ini)
        $guru1 = Teacher::create(['nama_guru' => 'Walas & Guru Sesi 1', 'shift_pagi' => true, 'is_active' => true]);
        $userGuru1 = User::create([
            'name' => $guru1->nama_guru,
            'email' => 'g1_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru1->id_guru,
        ]);

        $guru2 = Teacher::create([
            'nama_guru' => 'Guru Sesi 2 & Piket',
            'shift_pagi' => true,
            'piket_pagi' => [$hariIni],
            'is_active' => true,
        ]);
        $userGuru2 = User::create([
            'name' => $guru2->nama_guru,
            'email' => 'g2_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru2->id_guru,
        ]);

        $kelas = Clas::create([
            'nama_kelas' => 'X ABSEN ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru1->id_guru,
            'is_active' => true,
        ]);

        $mapel1 = Subject::create(['nama_mapel' => 'Mapel Sesi 1 ' . uniqid(), 'kategori_mapel' => 'Umum', 'is_active' => true]);
        $mapel2 = Subject::create(['nama_mapel' => 'Mapel Sesi 2 ' . uniqid(), 'kategori_mapel' => 'Kejuruan', 'is_active' => true]);

        $cs1 = ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel1->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guru1->id_guru]);
        $cs2 = ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel2->id_mapel, 'durasi_jp' => 3, 'id_guru_mutlak' => $guru2->id_guru]);

        // 4 Siswa di kelas tersebut
        $sPetugas = Student::create(['nis' => 'PTG' . rand(1000, 9999), 'nama_siswa' => 'Sekretaris Kelas', 'id_kelas' => $kelas->id_kelas]);
        $sTelat = Student::create(['nis' => 'TLT' . rand(1000, 9999), 'nama_siswa' => 'Budi Datang Telat', 'id_kelas' => $kelas->id_kelas]);
        $sSakit = Student::create(['nis' => 'SKT' . rand(1000, 9999), 'nama_siswa' => 'Citra Sakit Pagi', 'id_kelas' => $kelas->id_kelas]);
        $sBolos = Student::create(['nis' => 'BLS' . rand(1000, 9999), 'nama_siswa' => 'Deni Bolos Sesi 2', 'id_kelas' => $kelas->id_kelas]);

        $uPetugas = User::create(['name' => $sPetugas->nama_siswa, 'email' => 'sp_' . uniqid() . '@test.local', 'password' => Hash::make('secret'), 'role' => 'STUDENT', 'id_siswa' => $sPetugas->id_siswa]);
        $uBiasa = User::create(['name' => $sBolos->nama_siswa, 'email' => 'sb_' . uniqid() . '@test.local', 'password' => Hash::make('secret'), 'role' => 'STUDENT', 'id_siswa' => $sBolos->id_siswa]);

        // 1. Siswa yang belum ditunjuk Wali Kelas ditolak (403)
        $this->actingAs($uBiasa)->get('/siswa/absen-harian')->assertStatus(403);

        // 2. Wali Kelas menunjuk $sPetugas sebagai Petugas Absen Kelas
        $this->actingAs($userGuru1)->post('/walikelas/petugas-absen', [
            'petugas_ids' => [$sPetugas->id_siswa],
        ])->assertRedirect();

        $this->assertTrue($sPetugas->fresh()->is_petugas_absen);

        // 3. Petugas Absen Kelas mengunggah foto selfie kelas pagi ini (wajib) lalu menginput absensi harian
        \App\Models\ClassDailyLink::getOrCreateForDate((int) $kelas->id_kelas, $today, $uPetugas->id)->update([
            'foto_kegiatan_pagi' => ['/storage/class-daily/test-selfie.jpg'],
        ]);

        // Input: Budi = ALPA (belum di kelas tanpa kabar), Citra = ALPA (ternyata ortu WA ke Walas), Deni & Petugas = HADIR
        $this->actingAs($uPetugas)->post('/siswa/absen-harian', [
            'records' => [
                ['id_siswa' => $sPetugas->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
                ['id_siswa' => $sTelat->id_siswa, 'status' => 'ALPA', 'keterangan' => 'Belum di bangku'],
                ['id_siswa' => $sSakit->id_siswa, 'status' => 'ALPA', 'keterangan' => 'Belum ada kabar'],
                ['id_siswa' => $sBolos->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa' => $sTelat->id_siswa,
            'tanggal' => $today,
            'status' => 'ALPA',
            'is_terlambat' => 0,
        ]);

        // 4. Petugas Piket mencatat Budi Terlambat -> otomatis mengubah ALPA menjadi HADIR + is_terlambat = true!
        $this->actingAs($userGuru2)->post('/guru/tugas-piket/siswa-telat', [
            'id_siswa' => $sTelat->id_siswa,
            'alasan' => 'Ban bocor',
            'tindakan' => 'Teguran lisan',
        ])->assertRedirect();

        $budiDaily = StudentDailyAttendance::where('id_siswa', $sTelat->id_siswa)->where('tanggal', $today)->firstOrFail();
        $this->assertEquals('HADIR', $budiDaily->status);
        $this->assertTrue($budiDaily->is_terlambat);

        // 5. Wali Kelas mengoreksi Citra dari ALPA menjadi SAKIT (karena ortu kirim WA ke Walas) -> terkunci dari overwrite siswa
        $this->actingAs($userGuru1)->post('/walikelas/absen-harian', [
            'tanggal' => $today,
            'records' => [
                ['id_siswa' => $sPetugas->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
                ['id_siswa' => $sTelat->id_siswa, 'status' => 'HADIR', 'keterangan' => 'Ban bocor'],
                ['id_siswa' => $sSakit->id_siswa, 'status' => 'SAKIT', 'keterangan' => 'Surat WA Ortu'],
                ['id_siswa' => $sBolos->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
            ],
        ])->assertRedirect();

        // Petugas siswa mencoba kirim ulang ALPA -> tidak boleh menimpa koreksi Wali Kelas maupun Piket!
        $this->actingAs($uPetugas)->post('/siswa/absen-harian', [
            'records' => [
                ['id_siswa' => $sTelat->id_siswa, 'status' => 'ALPA', 'keterangan' => ''],
                ['id_siswa' => $sSakit->id_siswa, 'status' => 'ALPA', 'keterangan' => ''],
            ],
        ])->assertRedirect();

        $this->assertEquals('SAKIT', StudentDailyAttendance::where('id_siswa', $sSakit->id_siswa)->where('tanggal', $today)->value('status'));
        $this->assertEquals('HADIR', StudentDailyAttendance::where('id_siswa', $sTelat->id_siswa)->where('tanggal', $today)->value('status'));

        // 6. Guru 1 membuka Sesi 1 -> otomatis mewarisi Citra = SAKIT, lainnya HADIR
        $this->actingAs($userGuru1)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $cs1->id_class_subject,
        ])->assertRedirect();

        $sesi1 = KbmSession::where('id_kelas', $kelas->id_kelas)->where('id_mapel', $mapel1->id_mapel)->where('tanggal', $today)->firstOrFail();
        $this->assertEquals('SAKIT', StudentAttendance::where('id_kbm_session', $sesi1->id)->where('id_siswa', $sSakit->id_siswa)->value('status'));
        $this->assertEquals('HADIR', StudentAttendance::where('id_kbm_session', $sesi1->id)->where('id_siswa', $sBolos->id_siswa)->value('status'));

        // Simpan presensi Sesi 1 (Deni HADIR di Sesi 1)
        $this->actingAs($userGuru1)->post("/guru/sesi-kbm/{$sesi1->id}/presensi", [
            'materi_log' => 'Materi Sesi 1',
            'students' => [
                ['id' => $sPetugas->id_siswa, 'status' => 'HADIR'],
                ['id' => $sTelat->id_siswa, 'status' => 'HADIR'],
                ['id' => $sSakit->id_siswa, 'status' => 'SAKIT'],
                ['id' => $sBolos->id_siswa, 'status' => 'HADIR'],
            ],
        ])->assertRedirect();

        // 7. Guru 2 membuka Sesi 2: Deni cabut/bolos (ALPA), sedangkan Budi izin pulang sakit dari UKS (SAKIT)
        $this->actingAs($userGuru2)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $cs2->id_class_subject,
        ])->assertRedirect();

        $sesi2 = KbmSession::where('id_kelas', $kelas->id_kelas)->where('id_mapel', $mapel2->id_mapel)->where('tanggal', $today)->firstOrFail();

        $this->actingAs($userGuru2)->post("/guru/sesi-kbm/{$sesi2->id}/presensi", [
            'materi_log' => 'Materi Sesi 2',
            'students' => [
                ['id' => $sPetugas->id_siswa, 'status' => 'HADIR'],
                ['id' => $sTelat->id_siswa, 'status' => 'SAKIT'], // Pulang sakit -> TIDAK dianggap bolos!
                ['id' => $sSakit->id_siswa, 'status' => 'SAKIT'],
                ['id' => $sBolos->id_siswa, 'status' => 'ALPA'],  // Hadir Harian & Sesi 1 tapi ALPA di Sesi 2 -> NOTIF BOLOS!
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('attendance_anomalies', [
            'id_kbm_session' => $sesi2->id,
            'id_siswa' => $sBolos->id_siswa,
            'jenis_anomali' => 'BOLOS_SESI',
            'is_resolved' => 0,
        ]);
        $this->assertDatabaseMissing('attendance_anomalies', [
            'id_kbm_session' => $sesi2->id,
            'id_siswa' => $sTelat->id_siswa,
        ]);

        // 8. Verifikasi Laporan Kehadiran Siswa & Laporan Kehadiran Guru (Mode Sederhana: alpa_sesi guru = 0)
        $this->actingAs($admin)->get('/admin/laporan-kehadiran')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/kehadiran-guru')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('operationMode', 'SIMPLE')
                ->where('sessionSummary.0.alpa_sesi', 0)
            );
    }
}
