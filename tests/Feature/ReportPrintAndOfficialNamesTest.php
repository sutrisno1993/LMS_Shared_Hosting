<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\Bab;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\SchoolGradingConfig;
use App\Models\Student;
use App\Models\StudentAssessmentScore;
use App\Models\StudentDailyAttendance;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Models\VocationalProgram;
use App\Services\ReportPrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ReportPrintAndOfficialNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_terbilang_and_predikat_khs_calculations_are_accurate(): void
    {
        $service = new ReportPrintService();

        $this->assertSame('Tujuh Puluh Tiga', $service->terbilangNilai(73));
        $this->assertSame('Delapan Puluh Sembilan', $service->terbilangNilai(89));
        $this->assertSame('Enam Puluh', $service->terbilangNilai(60));
        $this->assertSame('Dua Belas', $service->terbilangNilai(12));
        $this->assertSame('Seratus', $service->terbilangNilai(100));
        $this->assertSame('Nol', $service->terbilangNilai(0));
        $this->assertSame('-', $service->terbilangNilai(null));

        // KKM 75: <75 Kurang, 75..83 Cukup, >=84 Baik
        $this->assertSame('Kurang', $service->predikatKhs(73, 75));
        $this->assertSame('Cukup', $service->predikatKhs(76, 75));
        $this->assertSame('Baik', $service->predikatKhs(89, 75));

        // KKM 80: <80 Kurang, 80..86 Cukup, >=87 Baik
        $this->assertSame('Kurang', $service->predikatKhs(79, 80));
        $this->assertSame('Cukup', $service->predikatKhs(82, 80));
        $this->assertSame('Cukup', $service->predikatKhs(84, 80));
        $this->assertSame('Baik', $service->predikatKhs(88, 80));
    }

    public function test_khs_sts_and_rapor_akhir_official_names_cutoff_override_cp_and_security(): void
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'default_kkm' => 75,
            'school_official_name' => 'SEKOLAH MENENGAH KEJURUAN 11 MARET',
            'school_sub_name' => 'SMK 11 MARET',
            'report_city' => 'Bekasi',
            'principal_name' => 'REZA PATRIOTA PUTRA, S.Kom',
            'sts_issue_date' => '2026-10-13',
            'sts_attendance_cutoff_date' => '2026-10-13',
            'sas_issue_date' => '2026-12-22',
            'sas_attendance_cutoff_date' => '2026-12-22',
            'khs_score_source' => 'MURNI_STS',
            'rapor_cp_mode' => 'CP_SEMESTER',
        ]);

        // Gunakan bobot SAS = 100% ujian SAS untuk pengujian deterministik angka 83, 83, 83, 82 -> 83
        SchoolGradingConfig::updateOrCreate(
            ['tipe_rapor' => 'AKHIR_SEMESTER'],
            [
                'skema_penilaian' => 'KOMBINASI_TP_SAS',
                'bobot_sumatif_tp' => 0,
                'bobot_sts' => 0,
                'bobot_sas' => 100,
                'bobot_formatif' => 0,
                'bobot_tugas' => 0,
                'bobot_absensi' => 0,
                'is_active' => true,
            ]
        );

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_rapor@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $guru1 = Teacher::create(['nama_guru' => 'Sutrisno', 'kode_guru' => 501, 'is_active' => true]);
        $uWalas1 = User::create([
            'name' => 'Sutrisno',
            'email' => 'walas1@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru1->id_guru,
        ]);

        $guru2 = Teacher::create(['nama_guru' => 'Guru Lain', 'kode_guru' => 502, 'is_active' => true]);

        VocationalProgram::create([
            'kode_jurusan' => 'TJKT',
            'bidang_keahlian' => 'Teknologi dan Rekayasa',
            'program_keahlian' => 'Teknik Jaringan Komputer dan Telekomunikasi',
            'konsentrasi_keahlian' => 'Teknik Komputer dan Jaringan',
        ]);

        $kelas1 = Clas::create([
            'nama_kelas' => 'X TKJ 1',
            'nama_resmi_rapor' => 'X Teknik Komputer dan Jaringan 1',
            'tingkat' => 'X',
            'jurusan' => 'TJKT',
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru1->id_guru,
            'is_active' => true,
        ]);

        $kelas2 = Clas::create([
            'nama_kelas' => 'XI RPL 1',
            'tingkat' => 'XI',
            'jurusan' => 'RPL',
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru2->id_guru,
            'is_active' => true,
        ]);

        $siswa1 = Student::create(['nis' => '252610082', 'nisn' => '0108409462', 'nama_siswa' => 'Karmila Tania Putri', 'id_kelas' => $kelas1->id_kelas]);
        $uSiswa1 = User::create([
            'name' => $siswa1->nama_siswa,
            'email' => 'karmila@test.local',
            'password' => Hash::make('secret'),
            'role' => 'STUDENT',
            'id_siswa' => $siswa1->id_siswa,
        ]);
        $siswa2 = Student::create(['nis' => '252610083', 'nama_siswa' => 'Siswa Peringkat Satu', 'id_kelas' => $kelas1->id_kelas]);
        $siswaLain = Student::create(['nis' => '252699999', 'nama_siswa' => 'Siswa Kelas Lain', 'id_kelas' => $kelas2->id_kelas]);

        $pai = Subject::create([
            'nama_mapel' => 'PAI (X)',
            'nama_resmi_rapor' => 'Pendidikan Agama Islam dan Budi Pekerti',
            'kategori_mapel' => 'Umum',
            'kelompok_rapor' => 'UMUM',
            'urutan_rapor' => 1,
            'kkm' => 75,
            'is_active' => true,
        ]);

        $subMapels = [];
        foreach ([
            ['Tek Jaringan X', 'Teknologi Jaringan Komputer', 83, 10],
            ['Dasar Jaringan X', 'Dasar Jaringan Komputer', 83, 11],
            ['Bisnis TI X', 'Bisnis Teknologi Informasi', 83, 12],
            ['K3LH X', 'K3LH', 82, 13],
        ] as [$shortName, $resmiName, $sasVal, $order]) {
            $subMapels[] = [
                'model' => Subject::create([
                    'nama_mapel' => $shortName,
                    'nama_resmi_rapor' => $resmiName,
                    'grup_rapor_produktif' => 'Dasar-dasar Teknik Jaringan Komputer dan Telekomunikasi',
                    'kategori_mapel' => 'Kejuruan',
                    'kelompok_rapor' => 'DASAR_KEAHLIAN',
                    'urutan_rapor' => $order,
                    'kkm' => 80,
                    'is_active' => true,
                ]),
                'sas' => $sasVal,
            ];
        }

        // Alokasikan ke Kelas 1 + buat nilai STS & SAS
        ClassSubject::create(['id_kelas' => $kelas1->id_kelas, 'id_mapel' => $pai->id_mapel, 'durasi_jp' => 3, 'id_guru_mutlak' => $guru1->id_guru]);
        CurriculumCp::create([
            'id_mapel' => $pai->id_mapel,
            'id_guru' => $guru1->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'elemen' => "Al-Qur'an dan Hadis",
            'kode_cp' => 'CP-PAI-1',
            'judul_cp' => 'Kompetisi Kebaikan',
            'deskripsi_cp' => 'Peserta didik mampu menganalisis ayat tentang berkompetisi dalam kebaikan.',
            'urutan' => 1,
            'status' => 'AKTIF',
        ]);

        $babPai = Bab::create(['id_mapel' => $pai->id_mapel, 'nama_bab' => 'Bab 1 PAI', 'urutan' => 1, 'semester' => 'GANJIL']);
        $stsPai = Assessment::create(['id_bab' => $babPai->id_bab, 'id_kelas' => $kelas1->id_kelas, 'id_mapel' => $pai->id_mapel, 'id_guru' => $guru1->id_guru, 'nama_asesmen' => 'STS PAI', 'kategori' => 'SUMATIF', 'bentuk_asesmen' => 'STS', 'tanggal' => '2026-10-05', 'status' => 'SELESAI', 'semester' => 'GANJIL']);
        $sasPai = Assessment::create(['id_bab' => $babPai->id_bab, 'id_kelas' => $kelas1->id_kelas, 'id_mapel' => $pai->id_mapel, 'id_guru' => $guru1->id_guru, 'nama_asesmen' => 'SAS PAI', 'kategori' => 'SUMATIF', 'bentuk_asesmen' => 'SAS', 'tanggal' => '2026-12-10', 'status' => 'SELESAI', 'semester' => 'GANJIL']);
        StudentAssessmentScore::create(['id_assessment' => $stsPai->id_assessment, 'id_siswa' => $siswa1->id_siswa, 'nilai' => 73]);
        StudentAssessmentScore::create(['id_assessment' => $stsPai->id_assessment, 'id_siswa' => $siswa2->id_siswa, 'nilai' => 95]);
        StudentAssessmentScore::create(['id_assessment' => $sasPai->id_assessment, 'id_siswa' => $siswa1->id_siswa, 'nilai' => 76]);
        StudentAssessmentScore::create(['id_assessment' => $sasPai->id_assessment, 'id_siswa' => $siswa2->id_siswa, 'nilai' => 95]);

        foreach ($subMapels as $sm) {
            $m = $sm['model'];
            ClassSubject::create(['id_kelas' => $kelas1->id_kelas, 'id_mapel' => $m->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guru1->id_guru]);
            $babSub = Bab::create(['id_mapel' => $m->id_mapel, 'nama_bab' => "Bab 1 {$m->nama_mapel}", 'urutan' => 1, 'semester' => 'GANJIL']);
            $sts = Assessment::create(['id_bab' => $babSub->id_bab, 'id_kelas' => $kelas1->id_kelas, 'id_mapel' => $m->id_mapel, 'id_guru' => $guru1->id_guru, 'nama_asesmen' => "STS {$m->nama_mapel}", 'kategori' => 'SUMATIF', 'bentuk_asesmen' => 'STS', 'tanggal' => '2026-10-05', 'status' => 'SELESAI', 'semester' => 'GANJIL']);
            $sas = Assessment::create(['id_bab' => $babSub->id_bab, 'id_kelas' => $kelas1->id_kelas, 'id_mapel' => $m->id_mapel, 'id_guru' => $guru1->id_guru, 'nama_asesmen' => "SAS {$m->nama_mapel}", 'kategori' => 'SUMATIF', 'bentuk_asesmen' => 'SAS', 'tanggal' => '2026-12-10', 'status' => 'SELESAI', 'semester' => 'GANJIL']);
            StudentAssessmentScore::create(['id_assessment' => $sts->id_assessment, 'id_siswa' => $siswa1->id_siswa, 'nilai' => 79]);
            StudentAssessmentScore::create(['id_assessment' => $sts->id_assessment, 'id_siswa' => $siswa2->id_siswa, 'nilai' => 92]);
            StudentAssessmentScore::create(['id_assessment' => $sas->id_assessment, 'id_siswa' => $siswa1->id_siswa, 'nilai' => $sm['sas']]);
            StudentAssessmentScore::create(['id_assessment' => $sas->id_assessment, 'id_siswa' => $siswa2->id_siswa, 'nilai' => 94]);
        }

        // Absensi harian hasil sinkron SI-Absen sebelum dan sesudah cut-off STS (2026-10-13)
        StudentDailyAttendance::create(['id_siswa' => $siswa1->id_siswa, 'id_kelas' => $kelas1->id_kelas, 'tanggal' => '2026-09-10', 'status' => 'SAKIT']);
        StudentDailyAttendance::create(['id_siswa' => $siswa1->id_siswa, 'id_kelas' => $kelas1->id_kelas, 'tanggal' => '2026-10-10', 'status' => 'SAKIT']);
        StudentDailyAttendance::create(['id_siswa' => $siswa1->id_siswa, 'id_kelas' => $kelas1->id_kelas, 'tanggal' => '2026-10-11', 'status' => 'IZIN']);
        StudentDailyAttendance::create(['id_siswa' => $siswa1->id_siswa, 'id_kelas' => $kelas1->id_kelas, 'tanggal' => '2026-11-15', 'status' => 'SAKIT']);
        StudentDailyAttendance::create(['id_siswa' => $siswa1->id_siswa, 'id_kelas' => $kelas1->id_kelas, 'tanggal' => '2026-11-20', 'status' => 'ALPA']);

        // Simpan kelengkapan Wali Kelas untuk SAS (termasuk baris ekskul rusak '0' yang harus disanitasi & sakit_override=8)
        $this->actingAs($uWalas1)->post('/walikelas/rapor-kelengkapan', [
            'id_siswa' => $siswa1->id_siswa,
            'periode' => 'SAS',
            'ekstrakurikuler' => [
                ['nama' => 'Pramuka', 'keterangan' => 'Aktif dan disiplin dalam kegiatan Pramuka.'],
                ['nama' => '0', 'keterangan' => 'Melaksanakan kegiatan dengan'],
            ],
            'sakit_override' => 8,
        ])->assertRedirect();

        // 1) Verifikasi KHS STS: 4 sub-mapel dipisah ke kelompok III, absensi cut-off 13 Okt -> S=2, I=1, A=0, peringkat = 2
        $this->actingAs($uWalas1)->get("/walikelas/rapor/cetak-khs/{$siswa1->id_siswa}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Reports/PrintKhsSts')
                ->where('header.nama_kelas_resmi', 'X Teknik Komputer dan Jaringan 1')
                ->where('header.program_keahlian', 'Teknik Jaringan Komputer dan Telekomunikasi')
                ->where('header.konsentrasi_keahlian', 'Teknik Komputer dan Jaringan')
                ->where('reports.0.groups.0.rows.0.nama_mapel', 'Pendidikan Agama Islam dan Budi Pekerti')
                ->where('reports.0.groups.0.rows.0.nilai', 73)
                ->where('reports.0.groups.0.rows.0.terbilang', 'Tujuh Puluh Tiga')
                ->where('reports.0.groups.0.rows.0.predikat', 'Kurang')
                ->has('reports.0.groups.2.rows', 4)
                ->where('reports.0.kehadiran.sakit', 2)
                ->where('reports.0.kehadiran.izin', 1)
                ->where('reports.0.kehadiran.alpa', 0)
                ->where('reports.0.peringkat', 2)
            );

        // 2) Verifikasi Rapor Akhir: 4 sub-mapel digabung ke 1 baris bernilai 83, ekskul '0' hilang, sakit override = 8 (raw = 3), CP auto-tarik
        $this->actingAs($uWalas1)->get("/walikelas/rapor/cetak-akhir/{$siswa1->id_siswa}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Reports/PrintRaporAkhir')
                ->where('header.fase', 'E')
                ->where('reports.0.umum_rows.0.capaian_kompetensi', "Aspek Al-Qur'an dan Hadis, Peserta didik mampu menganalisis ayat tentang berkompetisi dalam kebaikan.")
                ->has('reports.0.kejuruan_rows', 1)
                ->where('reports.0.kejuruan_rows.0.nama_mapel', 'Dasar-dasar Teknik Jaringan Komputer dan Telekomunikasi')
                ->where('reports.0.kejuruan_rows.0.nilai_akhir', 83)
                ->has('reports.0.kejuruan_rows.0.sub_mapels', 4)
                ->has('reports.0.ekstrakurikuler', 1)
                ->where('reports.0.ekstrakurikuler.0.nama', 'Pramuka')
                ->where('reports.0.ketidakhadiran.sakit', 8)
                ->where('reports.0.ketidakhadiran.raw_sakit', 3)
                ->where('reports.0.ketidakhadiran.alpa', 1)
            );

        // 3) Verifikasi Admin bisa edit narasi Capaian Kompetensi langsung
        $csPai = ClassSubject::where('id_kelas', $kelas1->id_kelas)->where('id_mapel', $pai->id_mapel)->firstOrFail();
        $this->actingAs($admin)->post('/admin/rapor/kelengkapan/capaian', [
            'id_siswa' => $siswa1->id_siswa,
            'id_class_subject' => $csPai->id_class_subject,
            'nilai_akhir' => 76,
            'deskripsi_capaian' => 'Narasi PAI telah disempurnakan Admin Kurikulum.',
        ])->assertRedirect();

        $this->actingAs($admin)->get("/admin/rapor/cetak-akhir?id_kelas={$kelas1->id_kelas}&id_siswa={$siswa1->id_siswa}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('reports.0.umum_rows.0.capaian_kompetensi', 'Narasi PAI telah disempurnakan Admin Kurikulum.')
            );

        // 4) Keamanan: Siswa ditolak (403) & Wali Kelas 1 tidak bisa mencetak siswa kelas lain (404)
        $this->actingAs($uSiswa1)->get('/walikelas/rapor/cetak-khs')->assertStatus(403);
        $this->actingAs($uWalas1)->get("/walikelas/rapor/cetak-khs/{$siswaLain->id_siswa}")->assertStatus(404);
    }
}
