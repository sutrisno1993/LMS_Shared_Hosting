<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassDailyLink;
use App\Models\ClassSubject;
use App\Models\Event;
use App\Models\KbmSession;
use App\Models\Student;
use App\Models\StudentDailyAttendance;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\MissedAttendanceAuditService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MissedAttendanceAuditTest extends TestCase
{
    use DatabaseTransactions;

    public function test_teacher_kbm_session_auto_fills_missing_daily_attendance_without_overwriting_piket(): void
    {
        AppSetting::current()->update(['operation_mode' => 'SIMPLE']);
        $today = now()->toDateString();

        $guru = Teacher::create(['nama_guru' => 'Guru AutoFill', 'shift_pagi' => true, 'is_active' => true]);
        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'g_autofill_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
        ]);

        $kelas = Clas::create([
            'nama_kelas' => 'XI AUTOFILL ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru->id_guru,
            'is_active' => true,
        ]);

        $mapel = Subject::create(['nama_mapel' => 'Pemrograman Web ' . uniqid(), 'kategori_mapel' => 'Kejuruan', 'is_active' => true]);
        $cs = ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 2,
            'id_guru_mutlak' => $guru->id_guru,
        ]);

        $s1 = Student::create(['nis' => 'AF1' . rand(1000, 9999), 'nama_siswa' => 'Andi Hadir', 'id_kelas' => $kelas->id_kelas]);
        $s2 = Student::create(['nis' => 'AF2' . rand(1000, 9999), 'nama_siswa' => 'Budi Sakit', 'id_kelas' => $kelas->id_kelas]);
        $s3 = Student::create(['nis' => 'AF3' . rand(1000, 9999), 'nama_siswa' => 'Cici Telat Piket', 'id_kelas' => $kelas->id_kelas]);

        // Cici sudah dicatat Terlambat oleh Piket sebelumnya
        StudentDailyAttendance::create([
            'id_siswa' => $s3->id_siswa,
            'id_kelas' => $kelas->id_kelas,
            'tanggal' => $today,
            'status' => 'HADIR',
            'is_terlambat' => true,
            'waktu_datang' => '07:25:00',
            'recorded_by_role' => 'PIKET',
            'is_locked_walas' => false,
        ]);

        // Guru membuka sesi KBM dan menyimpan presensi (kelas belum mengisi absen harian untuk s1 & s2)
        $this->actingAs($userGuru)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $cs->id_class_subject,
        ])->assertRedirect();

        $session = KbmSession::where('id_kelas', $kelas->id_kelas)
            ->where('id_mapel', $mapel->id_mapel)
            ->where('tanggal', $today)
            ->firstOrFail();

        $this->actingAs($userGuru)->post("/guru/sesi-kbm/{$session->id}/presensi", [
            'materi_log' => 'Materi Laravel',
            'students' => [
                ['id' => $s1->id_siswa, 'status' => 'HADIR'],
                ['id' => $s2->id_siswa, 'status' => 'SAKIT'],
                ['id' => $s3->id_siswa, 'status' => 'HADIR'],
            ],
        ])->assertRedirect();

        // s1 & s2 otomatis terisi di student_daily_attendances oleh GURU
        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa' => $s1->id_siswa,
            'tanggal' => $today,
            'status' => 'HADIR',
            'recorded_by_role' => 'GURU',
        ]);
        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa' => $s2->id_siswa,
            'tanggal' => $today,
            'status' => 'SAKIT',
            'recorded_by_role' => 'GURU',
        ]);

        // s3 TIDAK tertimpa (tetap PIKET + is_terlambat = true)
        $ciciDaily = StudentDailyAttendance::where('id_siswa', $s3->id_siswa)->where('tanggal', $today)->firstOrFail();
        $this->assertEquals('PIKET', $ciciDaily->recorded_by_role);
        $this->assertTrue($ciciDaily->is_terlambat);
    }

    public function test_mandatory_selfie_for_today_and_walas_backfill_toggle_for_past_dates(): void
    {
        $today = now()->toDateString();
        $pastDate = now()->subDays(2)->toDateString();

        $walas = Teacher::create(['nama_guru' => 'Walas Toggle', 'shift_pagi' => true, 'is_active' => true]);
        $userWalas = User::create([
            'name' => $walas->nama_guru,
            'email' => 'wt_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $walas->id_guru,
        ]);

        $kelas = Clas::create([
            'nama_kelas' => 'X TOGGLE ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $walas->id_guru,
            'is_active' => true,
            'allow_student_backfill_attendance' => false,
        ]);

        $petugas = Student::create([
            'nis' => 'PTG' . rand(1000, 9999),
            'nama_siswa' => 'Sekretaris Kepercayaan',
            'id_kelas' => $kelas->id_kelas,
            'is_petugas_absen' => true,
        ]);
        $userPetugas = User::create([
            'name' => $petugas->nama_siswa,
            'email' => 'up_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'STUDENT',
            'id_siswa' => $petugas->id_siswa,
        ]);

        // 1. Hari ini TANPA foto selfie -> DITOLAK (tidak tersimpan ke DB, session error)
        $this->actingAs($userPetugas)->post('/siswa/absen-harian', [
            'tanggal' => $today,
            'records' => [
                ['id_siswa' => $petugas->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
            ],
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('student_daily_attendances', [
            'id_siswa' => $petugas->id_siswa,
            'tanggal' => $today,
        ]);

        // 2. Setelah unggah foto selfie pagi -> BERHASIL tersimpan
        ClassDailyLink::getOrCreateForDate((int) $kelas->id_kelas, $today, $userPetugas->id)->update([
            'foto_kegiatan_pagi' => ['/storage/class-daily/selfie-pagi.jpg'],
        ]);

        $this->actingAs($userPetugas)->post('/siswa/absen-harian', [
            'tanggal' => $today,
            'records' => [
                ['id_siswa' => $petugas->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
            ],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa' => $petugas->id_siswa,
            'tanggal' => $today,
            'status' => 'HADIR',
        ]);

        // 3. Default (allow_student_backfill_attendance = false): Petugas mencoba isi tanggal lampau -> 403 Forbidden
        $this->actingAs($userPetugas)->post('/siswa/absen-harian', [
            'tanggal' => $pastDate,
            'records' => [
                ['id_siswa' => $petugas->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
            ],
        ])->assertStatus(403);

        // 4. Wali Kelas MEMBUKA akses susulan sementara
        $this->actingAs($userWalas)->post('/walikelas/absen-harian/toggle-backfill', [
            'allow' => true,
        ])->assertRedirect();

        $this->assertTrue($kelas->fresh()->allow_student_backfill_attendance);

        // 5. Petugas sekarang BERHASIL mengisi tanggal lampau (tanpa wajib selfie untuk backfill)
        $this->actingAs($userPetugas)->post('/siswa/absen-harian', [
            'tanggal' => $pastDate,
            'records' => [
                ['id_siswa' => $petugas->id_siswa, 'status' => 'IZIN', 'keterangan' => 'Susulan'],
            ],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('student_daily_attendances', [
            'id_siswa' => $petugas->id_siswa,
            'tanggal' => $pastDate,
            'status' => 'IZIN',
            'recorded_by_role' => 'PETUGAS_SISWA',
        ]);

        // 6. Wali Kelas MENUTUP kembali akses susulan -> Petugas kembali ditolak 403 untuk tanggal lampau
        $this->actingAs($userWalas)->post('/walikelas/absen-harian/toggle-backfill', [
            'allow' => false,
        ])->assertRedirect();

        $this->assertFalse($kelas->fresh()->allow_student_backfill_attendance);

        $this->actingAs($userPetugas)->post('/siswa/absen-harian', [
            'tanggal' => $pastDate,
            'records' => [
                ['id_siswa' => $petugas->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
            ],
        ])->assertStatus(403);
    }

    public function test_audit_service_excludes_weekends_and_school_holidays_and_renders_admin_pages(): void
    {
        // Gunakan bulan Oktober 2026 (1 Okt 2026 = Kamis, 2 Okt = Jumat, 3-4 Okt = Sabtu-Minggu, 5 Okt = Senin)
        Carbon::setTestNow(Carbon::create(2026, 10, 5, 10, 0, 0));

        try {
            $admin = User::create([
                'name' => 'Admin Audit',
                'email' => 'adm_audit_' . uniqid() . '@test.local',
                'password' => Hash::make('secret'),
                'role' => 'ADMIN',
            ]);

            $walas = Teacher::create([
                'nama_guru' => 'Ibu Wali Audit',
                'no_wa' => '081234567890',
                'shift_pagi' => true,
                'is_active' => true,
            ]);

            $kelas = Clas::create([
                'nama_kelas' => 'XII AUDIT ' . uniqid(),
                'shift_operasional' => 'PAGI',
                'id_guru_wali' => $walas->id_guru,
                'is_active' => true,
            ]);

            $siswa = Student::create([
                'nis' => 'AUD' . rand(1000, 9999),
                'nama_siswa' => 'Siswa Audit',
                'id_kelas' => $kelas->id_kelas,
                'is_petugas_absen' => true,
            ]);

            // 2 Okt 2026 (Jumat) dijadikan Hari Libur Penuh (jam_ke kosong, target_shift null = semua shift)
            Event::create([
                'nama_event' => 'Libur Nasional Test',
                'tanggal' => '2026-10-02',
                'target_shift' => null,
                'jam_ke' => null,
                'target_kelas' => null,
            ]);

            // Isi absensi hanya untuk 1 Okt 2026 (Kamis), biarkan 5 Okt 2026 (Senin / hari ini) kosong
            StudentDailyAttendance::create([
                'id_siswa' => $siswa->id_siswa,
                'id_kelas' => $kelas->id_kelas,
                'tanggal' => '2026-10-01',
                'status' => 'HADIR',
                'recorded_by_role' => 'PETUGAS_SISWA',
            ]);

            $service = app(MissedAttendanceAuditService::class);
            $audit = $service->buildMonthlyAudit(10, 2026, (int) $kelas->id_kelas);

            // Hari efektif 1..5 Okt 2026 untuk kelas ini:
            // 1 Okt (Kamis) = efektif (TERISI)
            // 2 Okt (Jumat) = LIBUR EVENT (DIKECUALIKAN)
            // 3-4 Okt = SABTU-MINGGU (DIKECUALIKAN)
            // 5 Okt (Senin / hari ini) = efektif (KELEWAT)
            $this->assertCount(1, $audit['class_rows']);
            $row = $audit['class_rows'][0];
            $this->assertEquals(2, $row['effective_days']);
            $this->assertEquals(1, $row['filled_days']);
            $this->assertEquals(1, $row['missed_days']);
            $this->assertEquals(['2026-10-05'], array_column($row['missed_dates'], 'tanggal'));
            $this->assertEquals('6281234567890', $row['no_hp_wali']);
            $this->assertEquals(['Siswa Audit'], $row['petugas_absen']);

            // Verifikasi halaman Admin Laporan Kehadiran (?tab=KELEWAT) & Dashboard Admin
            $this->actingAs($admin)->get('/admin/laporan-kehadiran?tab=KELEWAT&bulan=10&tahun=2026&id_kelas=' . $kelas->id_kelas)
                ->assertStatus(200)
                ->assertInertia(fn ($page) => $page
                    ->where('initialTab', 'KELEWAT')
                    ->where('missedAudit.class_rows.0.missed_days', 1)
                );

            $this->actingAs($admin)->get('/admin/dashboard')
                ->assertStatus(200)
                ->assertInertia(fn ($page) => $page
                    ->has('missedAttendanceSummary.today_info')
                    ->has('missedAttendanceSummary.monthly_summary')
                );
        } finally {
            Carbon::setTestNow();
        }
    }
}
