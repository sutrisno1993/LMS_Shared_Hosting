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

    public function test_teacher_leave_request_and_curriculum_approval_updates_alpa_sessions_to_sakit(): void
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

        // Sesi KBM hari ini yang terlanjur tercatat ALPA
        $session = KbmSession::create([
            'tanggal' => $today,
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'id_guru_terjadwal' => $guru->id_guru,
            'status_sesi' => 'PENDING',
            'status_guru' => 'ALPA',
        ]);

        // 1. Guru mengajukan SAKIT dengan foto bukti
        $this->actingAs($userGuru)->post('/guru/izin-sakit', [
            'jenis' => 'SAKIT',
            'tanggal_mulai' => $today,
            'tanggal_selesai' => $today,
            'alasan' => 'Demam tinggi, ada surat dokter',
            'foto_bukti' => UploadedFile::fake()->image('surat_dokter.jpg'),
        ])->assertSessionHas('success');

        $leave = TeacherLeaveRequest::where('id_guru', $guru->id_guru)->firstOrFail();
        $this->assertEquals('PENDING', $leave->status);

        // Sebelum di-ACC, sesi masih ALPA
        $this->assertEquals('ALPA', $session->fresh()->status_guru);

        // 2. Admin Kurikulum ACC pengajuan
        $this->actingAs($admin)->post("/admin/izin-guru/{$leave->id}/approve", [
            'catatan_kurikulum' => 'Semoga lekas sembuh',
        ])->assertSessionHas('success');

        $this->assertEquals('APPROVED', $leave->fresh()->status);

        // teacher_attendances tercatat SAKIT
        $this->assertDatabaseHas('teacher_attendances', [
            'id_guru' => $guru->id_guru,
            'tanggal' => $today,
            'status' => 'SAKIT',
        ]);

        // Sesi KBM yang tadinya ALPA otomatis berubah menjadi DISPENSASI (tidak lagi ALPA)!
        $this->assertEquals('DISPENSASI', $session->fresh()->status_guru);
    }

    public function test_rejected_leave_does_not_change_attendance(): void
    {
        Storage::fake('public');
        $today = now()->toDateString();

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'adm_rej_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);
        $guru = Teacher::create(['nama_guru' => 'Guru Izin Ditolak', 'shift_pagi' => true, 'is_active' => true]);

        $leave = TeacherLeaveRequest::create([
            'id_guru' => $guru->id_guru,
            'jenis' => 'IZIN',
            'tanggal_mulai' => $today,
            'tanggal_selesai' => $today,
            'alasan' => 'Keperluan pribadi',
            'foto_bukti' => '/storage/teacher-leaves/dummy.jpg',
            'status' => 'PENDING',
        ]);

        $this->actingAs($admin)->post("/admin/izin-guru/{$leave->id}/reject", [
            'catatan_kurikulum' => 'Bukti kurang jelas',
        ])->assertSessionHas('success');

        $this->assertEquals('REJECTED', $leave->fresh()->status);
        $this->assertDatabaseMissing('teacher_attendances', [
            'id_guru' => $guru->id_guru,
            'tanggal' => $today,
        ]);
    }
}
