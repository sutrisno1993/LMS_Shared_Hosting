<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\KbmSession;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\StudentAssessmentScore;
use App\Models\StudentAttendance;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MidAndFinalGradingFormulaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_official_mid_bayangan_and_final_pas_formulas_with_session_attendance_and_timeline_warning(): void
    {
        $guru = Teacher::create(['nama_guru' => 'Guru Nilai', 'is_active' => true]);
        $userGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'gn_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
        ]);

        $kelas = Clas::create(['nama_kelas' => 'X TBSM 2 ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $mapel = Subject::create(['nama_mapel' => 'Produktif ' . uniqid(), 'kategori_mapel' => 'Kejuruan', 'is_active' => true]);
        ClassSubject::create(['id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 4, 'id_guru_mutlak' => $guru->id_guru]);

        $siswa = Student::create(['nis' => '262710119', 'nisn' => '0101639555', 'nama_siswa' => 'Abdul Wahid', 'id_kelas' => $kelas->id_kelas]);

        // 1. Absensi Sesi Mapel: 2 sesi -> 1 HADIR, 1 SAKIT => hanya HADIR = 100%, jadi Absensi = 50%
        $s1 = KbmSession::create(['tanggal' => now()->toDateString(), 'id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'id_guru_terjadwal' => $guru->id_guru, 'status_sesi' => 'SELESAI', 'status_guru' => 'HADIR']);
        $s2 = KbmSession::create(['tanggal' => now()->subDay()->toDateString(), 'id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'id_guru_terjadwal' => $guru->id_guru, 'status_sesi' => 'SELESAI', 'status_guru' => 'HADIR']);
        StudentAttendance::create(['id_kbm_session' => $s1->id, 'id_siswa' => $siswa->id_siswa, 'status' => 'HADIR', 'metode' => 'MANUAL_GURU']);
        StudentAttendance::create(['id_kbm_session' => $s2->id, 'id_siswa' => $siswa->id_siswa, 'status' => 'SAKIT', 'metode' => 'MANUAL_GURU']);

        // 2. NH (Rata-rata TP) = 80
        $bab = \App\Models\Bab::create(['id_mapel' => $mapel->id_mapel, 'nama_bab' => 'Bab 1', 'urutan' => 1, 'semester' => 'GANJIL']);
        $cp = CurriculumCp::create(['id_mapel' => $mapel->id_mapel, 'id_guru' => $guru->id_guru, 'kode_cp' => 'CP-1', 'judul_cp' => 'CP', 'deskripsi_cp' => 'Desc', 'urutan' => 1]);
        $tp = LearningObjective::create(['id_cp' => $cp->id_cp, 'id_mapel' => $mapel->id_mapel, 'id_guru' => $guru->id_guru, 'kode_tp' => 'TP-1', 'deskripsi_tp' => 'TP', 'urutan' => 1]);
        $nhAssessment = Assessment::create(['id_bab' => $bab->id_bab, 'id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'id_guru' => $guru->id_guru, 'nama_asesmen' => 'NH 1', 'kategori' => 'SUMATIF', 'bentuk_asesmen' => 'TUGAS', 'status' => 'SELESAI']);
        $nhAssessment->learningObjectives()->attach($tp->id_tp);
        StudentAssessmentScore::create(['id_assessment' => $nhAssessment->id_assessment, 'id_siswa' => $siswa->id_siswa, 'nilai' => 80]);

        // 3. PTS = 70, PAS = 90
        $sts = Assessment::create(['id_bab' => $bab->id_bab, 'id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'id_guru' => $guru->id_guru, 'nama_asesmen' => 'PTS', 'kategori' => 'SUMATIF', 'bentuk_asesmen' => 'STS', 'status' => 'SELESAI']);
        StudentAssessmentScore::create(['id_assessment' => $sts->id_assessment, 'id_siswa' => $siswa->id_siswa, 'nilai' => 70]);
        $sas = Assessment::create(['id_bab' => $bab->id_bab, 'id_kelas' => $kelas->id_kelas, 'id_mapel' => $mapel->id_mapel, 'id_guru' => $guru->id_guru, 'nama_asesmen' => 'PAS', 'kategori' => 'SUMATIF', 'bentuk_asesmen' => 'SAS', 'status' => 'SELESAI']);
        StudentAssessmentScore::create(['id_assessment' => $sas->id_assessment, 'id_siswa' => $siswa->id_siswa, 'nilai' => 90]);

        $rows = app(GradingService::class)->calculateOfficialMidAndFinal($kelas->id_kelas, $mapel->id_mapel);
        $this->assertCount(1, $rows);
        $r = $rows[0];

        // Mid (Rapor Bayangan): 0.10*50 + 0.60*80 + 0.30*70 = 5 + 48 + 21 = 74
        $this->assertEquals(50.0, $r['absensi']);
        $this->assertEquals(80.0, $r['nh']);
        $this->assertEquals(74, $r['nr_bayangan']);

        // Akhir (PAS): 0.60*80 + 0.15*70 + 0.25*90 = 48 + 10.5 + 22.5 = 81
        $this->assertEquals(81, $r['nr_akhir']);

        // 4. Timeline PTS di luar jadwal -> muncul warning di Guru/NilaiAkhir
        AppSetting::current()->update([
            'pts_input_start' => now()->subDays(10)->toDateString(),
            'pts_input_end' => now()->subDays(5)->toDateString(),
        ]);

        $this->actingAs($userGuru)->get("/guru/nilai-akhir?id_kelas={$kelas->id_kelas}&id_mapel={$mapel->id_mapel}")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('ptsTimeline.is_within', false)
                ->whereNotNull('ptsTimeline.warning')
            );
    }
}
