<?php

namespace Tests\Feature;

use App\Models\Clas;
use App\Models\PasswordResetRequest;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordResetRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_walas_reset_request_pages_load_user_teacher_and_student_relations(): void
    {
        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_reset@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $teacher = Teacher::create([
            'nama_guru' => 'Pak Reset Guru',
            'kode_guru' => 777,
            'no_wa' => '081234567890',
            'is_active' => true,
        ]);

        $teacherUser = User::create([
            'name' => 'Pak Reset Guru',
            'email' => 'guru_reset@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $teacher->id_guru,
        ]);

        PasswordResetRequest::create([
            'user_id' => $teacherUser->id,
            'role' => 'TEACHER',
            'new_password' => Hash::make('Baru1234!'),
            'status' => 'PENDING',
        ]);

        $kelas = Clas::create([
            'nama_kelas' => 'X TKJ 1',
            'tingkat' => 'X',
            'jurusan' => 'TJKT',
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $teacher->id_guru,
            'is_active' => true,
        ]);

        $student = Student::create([
            'nis' => '267771',
            'nisn' => '00998877',
            'nama_siswa' => 'Siswa Reset',
            'id_kelas' => $kelas->id_kelas,
        ]);

        $studentUser = User::create([
            'name' => 'Siswa Reset',
            'email' => 'siswa_reset@test.local',
            'password' => Hash::make('secret'),
            'role' => 'STUDENT',
            'id_siswa' => $student->id_siswa,
        ]);

        PasswordResetRequest::create([
            'user_id' => $studentUser->id,
            'role' => 'STUDENT',
            'new_password' => Hash::make('SiswaBaru123'),
            'status' => 'PENDING',
        ]);

        $this->actingAs($admin)
            ->get('/admin/reset-requests')
            ->assertOk();

        $this->actingAs($teacherUser)
            ->get('/walikelas/reset-requests')
            ->assertOk();
    }
}
