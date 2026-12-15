<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentGradeDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_grades_page_shows_per_task_breakdown_warning_counts_and_deduplicates_multi_teacher_subject(): void
    {
        $guru1 = Teacher::create(['nama_guru' => 'Pak Budi', 'kode_guru' => 11, 'is_active' => true]);
        $guru2 = Teacher::create(['nama_guru' => 'Pak Andi', 'kode_guru' => 12, 'is_active' => true]);

        $kelas = Clas::create(['nama_kelas' => 'X TKJ 1', 'tingkat' => 'X', 'jurusan' => 'TKJ', 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $subject = Subject::create([
            'nama_mapel' => 'Dasar-Dasar TJKT (X)',
            'nama_resmi_rapor' => 'Dasar-Dasar TJKT',
            'kategori_mapel' => 'PRODUKTIF',
            'kkm' => 75,
            'is_active' => true,
        ]);

        // Multi-guru pada 1 mapel produktif
        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $subject->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guru1->id_guru]);
        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $subject->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guru2->id_guru]);

        $siswa = Student::create(['nis' => '2627001', 'nisn' => '0101001', 'nama_siswa' => 'Raka Pratama', 'id_kelas' => $kelas->id_kelas]);
        $userSiswa = User::create([
            'name' => $siswa->nama_siswa,
            'email' => 'raka@student.local',
            'password' => Hash::make('password123'),
            'role' => 'STUDENT',
            'id_siswa' => $siswa->id_siswa,
        ]);

        $cp = CurriculumCp::create([
            'id_guru' => $guru1->id_guru,
            'id_mapel' => $subject->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'EL-1',
            'judul_cp' => 'Proses Bisnis',
            'deskripsi_cp' => 'Memahami proses bisnis.',
            'urutan' => 1,
            'status' => 'AKTIF',
        ]);

        $tp = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $guru1->id_guru,
            'id_mapel' => $subject->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1.1',
            'deskripsi_tp' => 'Menjelaskan proses bisnis.',
            'batas_kktp' => 75,
            'urutan' => 1,
        ]);

        $t1 = Assignment::create([
            'id_tp' => $tp->id_tp,
            'id_mapel' => $subject->id_mapel,
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guru1->id_guru,
            'judul' => 'Tugas 1',
            'status' => 'AKTIF',
            'urutan_tp' => 1,
        ]);
        $t2 = Assignment::create([
            'id_tp' => $tp->id_tp,
            'id_mapel' => $subject->id_mapel,
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guru1->id_guru,
            'judul' => 'Tugas 2',
            'status' => 'AKTIF',
            'urutan_tp' => 2,
        ]);
        $t3 = Assignment::create([
            'id_tp' => $tp->id_tp,
            'id_mapel' => $subject->id_mapel,
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guru2->id_guru,
            'judul' => 'Tugas 3',
            'status' => 'AKTIF',
            'urutan_tp' => 3,
        ]);

        // Tugas 1: Tuntas (85), Tugas 2: Di Bawah KKM (60), Tugas 3: Kosong
        AssignmentSubmission::create([
            'id_tugas' => $t1->id_tugas,
            'id_siswa' => $siswa->id_siswa,
            'file_path' => 'submissions/t1.pdf',
            'file_name' => 't1.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
            'status' => 'DINILAI',
            'nilai' => 85,
            'first_submitted_at' => now(),
        ]);
        AssignmentSubmission::create([
            'id_tugas' => $t2->id_tugas,
            'id_siswa' => $siswa->id_siswa,
            'file_path' => 'submissions/t2.pdf',
            'file_name' => 't2.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
            'status' => 'DINILAI',
            'nilai' => 60,
            'first_submitted_at' => now(),
        ]);

        $this->actingAs($userSiswa)->get('/siswa/nilai')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Siswa/Nilai')
                ->has('nilaiList', 1)
                ->where('nilaiList.0.nama', 'Dasar-Dasar TJKT')
                ->where('nilaiList.0.guru', 'Pak Budi, Pak Andi')
                ->where('nilaiList.0.empty_count', 1)
                ->where('nilaiList.0.below_kkm_count', 1)
                ->where('nilaiList.0.has_warning', true)
                ->has('nilaiList.0.tasks', 3)
                ->where('nilaiList.0.tasks.0.status_key', 'TUNTAS')
                ->where('nilaiList.0.tasks.0.nilai', 85)
                ->where('nilaiList.0.tasks.1.status_key', 'DIBAWAH_KKM')
                ->where('nilaiList.0.tasks.1.nilai', 60)
                ->where('nilaiList.0.tasks.2.status_key', 'KOSONG')
            );
    }
}
