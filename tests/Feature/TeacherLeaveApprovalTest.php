<?php

namespace Tests\Feature;

use App\Models\Clas;
use App\Models\KbmSession;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherLeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeacherLeaveApprovalTest extends TestCase
{
    use DatabaseTransactions;

    public function test_teacher_leave_is_immediately_active_on_submit_and_stays_active_on_admin_approve(): void
    {
        Storage::fake('public');
        $today = now()->toDateString();

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'adm_leave_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $guru = Teacher::create(['nama_guru' => 'Guru Sakit', 'shift_pagi' => true, 'is_active' => true]);
        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'gl_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
        ]);

        $kelas = Clas::create(['nama_kelas' => 'XI LEAVE ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $mapel = Subject::create(['nama_mapel' => 'Fisika ' . uniqid(), 'kategori_mapel' => 'Umum', 'is_active' => true]);

        // Sesi KBM hari ini yang masih PENDING / terlanjur ALPA
        $session = KbmSession::create([
            'tanggal' => $today,
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'id_guru_terjadwal' => $guru->id_guru,
            'status_sesi' => 'PENDING',
            'status_guru' => 'ALPA',
        ]);

        // 1. Guru mengajukan SAKIT dengan foto bukti -> harus LANGSUNG AKTIF walau Admin belum approve
        $this->actingAs($userGuru)->post('/guru/izin-sakit', [
            'jenis' => 'SAKIT',
            'tanggal_mulai' => $today,
            'tanggal_selesai' => $today,
            'alasan' => 'Demam tinggi, ada surat dokter',
            'foto_bukti' => UploadedFile::fake()->image('surat_dokter.jpg'),
        ])->assertSessionHas('success');

        $leave = TeacherLeaveRequest::where('id_guru', $guru->id_guru)->firstOrFail();
        $this->assertEquals('PENDING', $leave->status);

        // Sebelum Admin ACC pun, teacher_attendances & sesi KBM sudah langsung aktif SAKIT / DISPENSASI
        $this->assertDatabaseHas('teacher_attendances', [
            'id_guru' => $guru->id_guru,
            'tanggal' => $today,
            'shift' => 'PAGI',
            'status' => 'SAKIT',
        ]);
        $this->assertEquals('DISPENSASI', $session->fresh()->status_guru);

        // 2. Admin Kurikulum meninjau & menyetujui permanen
        $this->actingAs($admin)->post("/admin/izin-guru/{$leave->id}/approve", [
            'catatan_kurikulum' => 'Semoga lekas sembuh',
        ])->assertSessionHas('success');

        $this->assertEquals('APPROVED', $leave->fresh()->status);
        $this->assertDatabaseHas('teacher_attendances', [
            'id_guru' => $guru->id_guru,
            'tanggal' => $today,
            'status' => 'SAKIT',
        ]);
        $this->assertEquals('DISPENSASI', $session->fresh()->status_guru);
    }

    public function test_admin_can_cancel_active_leave_and_automatically_convert_attendance_and_kbm_to_alpa(): void
    {
        Storage::fake('public');
        $today = now()->toDateString();

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'adm_rej_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);
        $guru = Teacher::create(['nama_guru' => 'Guru Izin Dibatalkan', 'shift_pagi' => true, 'is_active' => true]);
        $guruPengganti = Teacher::create(['nama_guru' => 'Guru Pengganti', 'shift_pagi' => true, 'is_active' => true]);
        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'gl_rej_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
        ]);

        $kelas = Clas::create(['nama_kelas' => 'X REJ ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $mapel = Subject::create(['nama_mapel' => 'Kimia ' . uniqid(), 'kategori_mapel' => 'Umum', 'is_active' => true]);

        $ownSession = KbmSession::create([
            'tanggal' => $today,
            'jam_ke' => 1,
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'id_guru_terjadwal' => $guru->id_guru,
            'status_sesi' => 'PENDING',
            'status_guru' => 'PENDING',
        ]);

        // Sesi yang nyata sudah diisi oleh guru pengganti (HADIR) tidak boleh tertimpa menjadi ALPA
        $invalSession = KbmSession::create([
            'tanggal' => $today,
            'jam_ke' => 2,
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'id_guru_terjadwal' => $guru->id_guru,
            'id_guru_aktual' => $guruPengganti->id_guru,
            'status_sesi' => 'SELESAI',
            'status_guru' => 'HADIR',
        ]);

        $this->actingAs($userGuru)->post('/guru/izin-sakit', [
            'jenis' => 'IZIN',
            'tanggal_mulai' => $today,
            'tanggal_selesai' => $today,
            'alasan' => 'Keperluan pribadi',
            'foto_bukti' => UploadedFile::fake()->image('bukti_izin.jpg'),
        ])->assertSessionHas('success');

        $leave = TeacherLeaveRequest::where('id_guru', $guru->id_guru)->firstOrFail();

        // Sebelum dibatalkan Admin: sudah langsung aktif IZIN & DISPENSASI
        $this->assertDatabaseHas('teacher_attendances', [
            'id_guru' => $guru->id_guru,
            'tanggal' => $today,
            'status' => 'IZIN',
        ]);
        $this->assertEquals('DISPENSASI', $ownSession->fresh()->status_guru);

        // Admin membatalkan izin karena bukti tidak valid -> otomatis jadi ALPA
        $this->actingAs($admin)->post("/admin/izin-guru/{$leave->id}/reject", [
            'catatan_kurikulum' => 'Bukti kurang jelas',
        ])->assertSessionHas('success');

        $this->assertEquals('REJECTED', $leave->fresh()->status);
        $this->assertDatabaseHas('teacher_attendances', [
            'id_guru' => $guru->id_guru,
            'tanggal' => $today,
            'shift' => 'PAGI',
            'status' => 'ALPA',
        ]);
        $this->assertEquals('ALPA', $ownSession->fresh()->status_guru);
        $this->assertEquals('HADIR', $invalSession->fresh()->status_guru);
    }
}
