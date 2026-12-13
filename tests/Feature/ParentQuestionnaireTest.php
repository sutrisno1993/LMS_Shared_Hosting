<?php

namespace Tests\Feature;

use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParentQuestionnaireTest extends TestCase
{
    use DatabaseTransactions;

    public function test_student_can_rate_simple_mode_teachers_and_parent_can_rate_walas_via_public_link(): void
    {
        $admin = User::create([
            'name' => 'Admin Kuesioner',
            'email' => 'adm_kues_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $walas = Teacher::create(['nama_guru' => 'Pak Budi Walas', 'shift_pagi' => true, 'is_active' => true]);
        $guruMapel = Teacher::create(['nama_guru' => 'Bu Sari Mapel', 'shift_pagi' => true, 'is_active' => true]);

        $kelas = Clas::create([
            'nama_kelas' => 'XI KUES ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $walas->id_guru,
            'is_active' => true,
        ]);

        $mapel = Subject::create(['nama_mapel' => 'Basis Data ' . uniqid(), 'kategori_mapel' => 'Kejuruan', 'is_active' => true]);
        ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 2,
            'id_guru_mutlak' => $guruMapel->id_guru,
        ]);

        $siswa = Student::create([
            'nis' => 'KS' . rand(1000, 9999),
            'nama_siswa' => 'Andi Kuesioner',
            'id_kelas' => $kelas->id_kelas,
        ]);
        $userSiswa = User::create([
            'name' => $siswa->nama_siswa,
            'email' => 'sk_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'STUDENT',
            'id_siswa' => $siswa->id_siswa,
        ]);

        // 1. Kuesioner GURU_MAPEL aktif -> siswa melihat Bu Sari Mapel dari ClassSubject
        $qMapel = Questionnaire::create([
            'judul' => 'Evaluasi Guru Mapel',
            'tipe' => 'GURU_MAPEL',
            'is_active' => true,
            'public_token' => 'tokmapel_' . uniqid(),
        ]);
        $qqMapel = QuestionnaireQuestion::create([
            'id_questionnaire' => $qMapel->id_questionnaire,
            'pertanyaan' => 'Apakah guru menjelaskan dengan jelas?',
        ]);

        $this->actingAs($userSiswa)->get('/siswa/kuesioner')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('targets.0.id_guru', $guruMapel->id_guru)
            );

        // Nonaktifkan GURU_MAPEL, aktifkan WALI_KELAS
        $qMapel->update(['is_active' => false]);

        $qWalas = Questionnaire::create([
            'judul' => 'Evaluasi Wali Kelas',
            'tipe' => 'WALI_KELAS',
            'is_active' => true,
            'public_token' => 'tokwalas_' . uniqid(),
        ]);
        $qqWalas = QuestionnaireQuestion::create([
            'id_questionnaire' => $qWalas->id_questionnaire,
            'pertanyaan' => 'Bagaimana komunikasi wali kelas dengan siswa dan orang tua?',
        ]);

        // 2. Murid menilai Wali Kelas via akun siswa (rating 4)
        $this->actingAs($userSiswa)->post('/siswa/kuesioner', [
            'id_questionnaire' => $qWalas->id_questionnaire,
            'id_guru_target' => $walas->id_guru,
            'responses' => [$qqWalas->id_q_question => 4],
            'komentar' => 'Sangat membantu di kelas',
        ])->assertSessionHas('success');

        // 3. Orang Tua menilai Wali Kelas via link publik (rating 5)
        $this->get("/evaluasi-walas/{$qWalas->public_token}/{$kelas->id_kelas}")
            ->assertStatus(200);

        $this->post("/evaluasi-walas/{$qWalas->public_token}/{$kelas->id_kelas}", [
            'id_siswa' => $siswa->id_siswa,
            'parent_name' => 'Ibu Andi',
            'responses' => [$qqWalas->id_q_question => 5],
            'komentar' => 'Komunikasi sangat baik di grup WA',
        ])->assertSessionHas('success');

        // Cegah pengisian ganda oleh orang tua untuk siswa yang sama
        $this->post("/evaluasi-walas/{$qWalas->public_token}/{$kelas->id_kelas}", [
            'id_siswa' => $siswa->id_siswa,
            'parent_name' => 'Ibu Andi',
            'responses' => [$qqWalas->id_q_question => 3],
        ])->assertSessionHas('error');

        // 4. Verifikasi laporan Admin menampilkan rata-rata gabungan (4.5), Murid (4), Orang Tua (5), dan classLinks
        $this->actingAs($admin)->get("/admin/kuesioner/{$qWalas->id_questionnaire}/report")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('rekapGuru.0.avg_rating', 4.5)
                ->where('rekapGuru.0.avg_rating_siswa', 4)
                ->where('rekapGuru.0.avg_rating_ortu', 5)
                ->where('rekapGuru.0.total_respon_siswa', 1)
                ->where('rekapGuru.0.total_respon_ortu', 1)
                ->has('classLinks')
            );
    }
}
