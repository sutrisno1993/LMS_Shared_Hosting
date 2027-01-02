<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CpClassTeacher;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherExcelGradeImportTest extends TestCase
{
    use RefreshDatabase;

    private function seedClassSubjectFixture(): array
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'default_kkm' => 75,
        ]);

        $guru = Teacher::create([
            'nama_guru' => 'Pak Guru Excel',
            'kode_guru' => 410,
            'is_active' => true,
        ]);
        $userGuru = User::create([
            'name' => 'Pak Guru Excel',
            'email' => 'guru_excel_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
        ]);

        $otherGuru = Teacher::create([
            'nama_guru' => 'Guru Lain',
            'kode_guru' => 411,
            'is_active' => true,
        ]);
        $userOtherGuru = User::create([
            'name' => 'Guru Lain',
            'email' => 'guru_lain_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $otherGuru->id_guru,
        ]);

        $kelas = Clas::create([
            'nama_kelas' => 'X TKJ 1',
            'tingkat' => 'X',
            'jurusan' => 'TJKT',
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru->id_guru,
            'is_active' => true,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Dasar Teknik Jaringan',
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'is_active' => true,
        ]);

        ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru->id_guru,
        ]);

        $s1 = Student::create([
            'nis' => '261001',
            'nama_siswa' => 'Andi Pertama',
            'id_kelas' => $kelas->id_kelas,
        ]);
        $s2 = Student::create([
            'nis' => '261002',
            'nama_siswa' => 'Budi Kedua',
            'id_kelas' => $kelas->id_kelas,
        ]);

        $cp = CurriculumCp::create([
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-TJKT-1',
            'judul_cp' => 'Jaringan Komputer Dasar',
            'deskripsi_cp' => 'Memahami dasar jaringan',
            'urutan' => 1,
            'is_global' => true,
        ]);

        $tp1 = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1',
            'deskripsi_tp' => 'Menjelaskan topologi jaringan',
            'urutan' => 1,
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 1,
        ]);

        $tp2 = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-2',
            'deskripsi_tp' => 'Mengkonfigurasi IP Address',
            'urutan' => 2,
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 1,
        ]);

        return compact('userGuru', 'userOtherGuru', 'kelas', 'mapel', 's1', 's2', 'tp1', 'tp2');
    }

    public function test_teacher_can_import_multi_tp_excel_and_update_susulan_without_overwriting_blank_cells(): void
    {
        $f = $this->seedClassSubjectFixture();

        // Upload tahap 1: Siswa 1 punya TP-1=80, TP-2=90, STS=84; Siswa 2 hanya TP-1=0 (valid 0), TP-2 kosong (belum ikut)
        $res1 = $this->actingAs($f['userGuru'])->post('/guru/nilai-akhir/import-excel', [
            'id_kelas' => $f['kelas']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'judul_penilaian' => 'Ulangan Harian Kertas',
            'tp_ids' => [$f['tp1']->id_tp, $f['tp2']->id_tp],
            'rows' => [
                [
                    'id_siswa' => $f['s1']->id_siswa,
                    'nis' => $f['s1']->nis,
                    'tp_scores' => [
                        $f['tp1']->id_tp => 80,
                        $f['tp2']->id_tp => 90,
                    ],
                    'sts' => 84,
                ],
                [
                    'id_siswa' => $f['s2']->id_siswa,
                    'nis' => $f['s2']->nis,
                    'tp_scores' => [
                        $f['tp1']->id_tp => 0,
                        $f['tp2']->id_tp => null,
                    ],
                    'sts' => null,
                ],
            ],
        ]);

        $res1->assertRedirect();
        $res1->assertSessionHasNoErrors();

        $this->assertEquals(1, Assignment::where('id_tp', $f['tp1']->id_tp)->where('bentuk_bukti', 'INPUT_GURU')->count());
        $this->assertEquals(1, Assignment::where('id_tp', $f['tp2']->id_tp)->where('bentuk_bukti', 'INPUT_GURU')->count());

        $grading = new GradingService();
        $end1 = $grading->calculateEndSemesterGrades($f['kelas']->id_kelas, $f['mapel']->id_mapel);
        $s1End1 = collect($end1['students'])->firstWhere('id_siswa', $f['s1']->id_siswa);
        $s2End1 = collect($end1['students'])->firstWhere('id_siswa', $f['s2']->id_siswa);

        $this->assertEquals(85.0, $s1End1['rata_tp']);
        $this->assertEquals(84.0, $s1End1['sts']);
        $this->assertEquals(0.0, $s2End1['rata_tp']); // Nilai 0 sah tetap terhitung
        $this->assertNull($s2End1['sts']);

        // Upload tahap 2 (susulan): Siswa 2 mengisi TP-2=76, Siswa 1 dikosongkan semua agar nilai lama TIDAK tertimpa
        $res2 = $this->actingAs($f['userGuru'])->post('/guru/nilai-akhir/import-excel', [
            'id_kelas' => $f['kelas']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'judul_penilaian' => 'Ulangan Harian Kertas',
            'tp_ids' => [$f['tp1']->id_tp, $f['tp2']->id_tp],
            'rows' => [
                [
                    'id_siswa' => $f['s1']->id_siswa,
                    'nis' => $f['s1']->nis,
                    'tp_scores' => [
                        $f['tp1']->id_tp => null,
                        $f['tp2']->id_tp => null,
                    ],
                ],
                [
                    'id_siswa' => $f['s2']->id_siswa,
                    'nis' => $f['s2']->nis,
                    'tp_scores' => [
                        $f['tp1']->id_tp => null,
                        $f['tp2']->id_tp => 76,
                    ],
                ],
            ],
        ]);

        $res2->assertRedirect();
        $res2->assertSessionHasNoErrors();

        // Tidak menduplikasi Assignment karena judul sama
        $this->assertEquals(1, Assignment::where('id_tp', $f['tp1']->id_tp)->where('bentuk_bukti', 'INPUT_GURU')->count());
        $this->assertEquals(1, Assignment::where('id_tp', $f['tp2']->id_tp)->where('bentuk_bukti', 'INPUT_GURU')->count());

        $end2 = $grading->calculateEndSemesterGrades($f['kelas']->id_kelas, $f['mapel']->id_mapel);
        $s1End2 = collect($end2['students'])->firstWhere('id_siswa', $f['s1']->id_siswa);
        $s2End2 = collect($end2['students'])->firstWhere('id_siswa', $f['s2']->id_siswa);

        $this->assertEquals(85.0, $s1End2['rata_tp']); // Nilai lama Siswa 1 tetap utuh
        $this->assertEquals(38.0, $s2End2['rata_tp']); // Rata-rata (0 + 76) / 2 = 38
    }

    public function test_non_assigned_teacher_and_out_of_range_scores_are_rejected(): void
    {
        $f = $this->seedClassSubjectFixture();

        $forbidden = $this->actingAs($f['userOtherGuru'])->post('/guru/nilai-akhir/import-excel', [
            'id_kelas' => $f['kelas']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'tp_ids' => [$f['tp1']->id_tp],
            'rows' => [
                [
                    'id_siswa' => $f['s1']->id_siswa,
                    'nis' => $f['s1']->nis,
                    'tp_scores' => [$f['tp1']->id_tp => 85],
                ],
            ],
        ]);
        $forbidden->assertStatus(403);

        $invalidScore = $this->actingAs($f['userGuru'])->post('/guru/nilai-akhir/import-excel', [
            'id_kelas' => $f['kelas']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'tp_ids' => [$f['tp1']->id_tp],
            'rows' => [
                [
                    'id_siswa' => $f['s1']->id_siswa,
                    'nis' => $f['s1']->nis,
                    'tp_scores' => [$f['tp1']->id_tp => 120],
                ],
            ],
        ]);
        $invalidScore->assertSessionHasErrors('rows');
    }

    public function test_team_teaching_teacher_cannot_import_excel_scores_for_partner_claimed_cp(): void
    {
        $f = $this->seedClassSubjectFixture();

        // Jadikan mapel produktif team teaching: userOtherGuru juga mengampu kelas yang sama + klaim CP kedua
        $f['mapel']->update(['kategori_mapel' => 'Produktif', 'grup_rapor_produktif' => 'TKJ']);
        ClassSubject::create([
            'id_kelas' => $f['kelas']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $f['userOtherGuru']->id_guru,
        ]);

        $cp1 = $f['tp1']->cp;
        $cp2 = CurriculumCp::create([
            'id_mapel' => $f['mapel']->id_mapel,
            'id_guru' => $f['userOtherGuru']->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-TJKT-2',
            'judul_cp' => 'Keamanan Jaringan',
            'deskripsi_cp' => 'Memahami keamanan jaringan',
            'urutan' => 2,
            'is_global' => true,
        ]);
        $tpPartner = LearningObjective::create([
            'id_cp' => $cp2->id_cp,
            'id_mapel' => $f['mapel']->id_mapel,
            'id_guru' => $f['userOtherGuru']->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-2.1',
            'deskripsi_tp' => 'Konfigurasi firewall',
            'urutan' => 1,
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 1,
        ]);

        // Guru 1 klaim CP-1, Guru 2 klaim CP-2
        CpClassTeacher::create([
            'id_cp' => $cp1->id_cp,
            'id_kelas' => $f['kelas']->id_kelas,
            'id_guru' => $f['userGuru']->id_guru,
        ]);
        CpClassTeacher::create([
            'id_cp' => $cp2->id_cp,
            'id_kelas' => $f['kelas']->id_kelas,
            'id_guru' => $f['userOtherGuru']->id_guru,
        ]);

        // Guru 1 mencoba upload nilai untuk TP milik CP-2 (diampu Guru 2) -> harus ditolak
        $blocked = $this->actingAs($f['userGuru'])->post('/guru/nilai-akhir/import-excel', [
            'id_kelas' => $f['kelas']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'tp_ids' => [$tpPartner->id_tp],
            'rows' => [
                [
                    'id_siswa' => $f['s1']->id_siswa,
                    'nis' => $f['s1']->nis,
                    'tp_scores' => [$tpPartner->id_tp => 88],
                ],
            ],
        ]);
        $blocked->assertSessionHasErrors('cp_claim');

        // Upload milik CP masing-masing tetap sah dan digabung ke 1 nilai rapor akhir mapel produktif
        $this->actingAs($f['userGuru'])->post('/guru/nilai-akhir/import-excel', [
            'id_kelas' => $f['kelas']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'tp_ids' => [$f['tp1']->id_tp],
            'rows' => [
                [
                    'id_siswa' => $f['s1']->id_siswa,
                    'nis' => $f['s1']->nis,
                    'tp_scores' => [$f['tp1']->id_tp => 80],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $this->actingAs($f['userOtherGuru'])->post('/guru/nilai-akhir/import-excel', [
            'id_kelas' => $f['kelas']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'tp_ids' => [$tpPartner->id_tp],
            'rows' => [
                [
                    'id_siswa' => $f['s1']->id_siswa,
                    'nis' => $f['s1']->nis,
                    'tp_scores' => [$tpPartner->id_tp => 90],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $end = (new GradingService())->calculateEndSemesterGrades($f['kelas']->id_kelas, $f['mapel']->id_mapel);
        $s1End = collect($end['students'])->firstWhere('id_siswa', $f['s1']->id_siswa);
        $this->assertEquals(85.0, $s1End['rata_tp']);
    }
}
