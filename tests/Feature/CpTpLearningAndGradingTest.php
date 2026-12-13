<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Bab;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\ReportCard;
use App\Models\SchoolGradingConfig;
use App\Models\Student;
use App\Models\StudentAssessmentScore;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CpTpLearningAndGradingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUpFixture(): array
    {
        Storage::fake('public');
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'default_kkm' => 75,
        ]);

        $admin = User::create([
            'name' => 'Admin Kurikulum',
            'email' => 'admin_km_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
            'can_monitor_curriculum' => true,
        ]);

        $guru1 = Teacher::create(['nama_guru' => 'Pak Budi Jaringan', 'is_active' => true]);
        $uGuru1 = User::create([
            'name' => $guru1->nama_guru,
            'email' => 'g1_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru1->id_guru,
        ]);

        $guru2 = Teacher::create(['nama_guru' => 'Bu Sari Lain', 'is_active' => true]);
        $uGuru2 = User::create([
            'name' => $guru2->nama_guru,
            'email' => 'g2_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru2->id_guru,
        ]);

        $kelas1 = Clas::create([
            'nama_kelas' => 'XI TJKT 1 ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru1->id_guru,
            'is_active' => true,
        ]);

        $kelas2 = Clas::create([
            'nama_kelas' => 'XI TJKT 2 ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru2->id_guru,
            'is_active' => true,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Administrasi Jaringan ' . uniqid(),
            'kategori_mapel' => 'Kejuruan',
            'kkm' => 75,
            'is_active' => true,
        ]);

        $cs1 = ClassSubject::create([
            'id_kelas' => $kelas1->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru1->id_guru,
        ]);

        $cs2 = ClassSubject::create([
            'id_kelas' => $kelas2->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru1->id_guru,
        ]);

        $siswaA = Student::create([
            'nis' => 'SA' . rand(1000, 9999),
            'nama_siswa' => 'Siswa A',
            'id_kelas' => $kelas1->id_kelas,
        ]);
        $uSiswaA = User::create([
            'name' => $siswaA->nama_siswa,
            'email' => 'sa_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'STUDENT',
            'id_siswa' => $siswaA->id_siswa,
        ]);

        $siswaB = Student::create([
            'nis' => 'SB' . rand(1000, 9999),
            'nama_siswa' => 'Siswa B',
            'id_kelas' => $kelas1->id_kelas,
        ]);
        $uSiswaB = User::create([
            'name' => $siswaB->nama_siswa,
            'email' => 'sb_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'STUDENT',
            'id_siswa' => $siswaB->id_siswa,
        ]);

        return compact('admin', 'guru1', 'uGuru1', 'guru2', 'uGuru2', 'kelas1', 'kelas2', 'mapel', 'cs1', 'cs2', 'siswaA', 'uSiswaA', 'siswaB', 'uSiswaB');
    }

    public function test_sequential_task_locking_anti_bypass_validation_dispensation_and_rejection(): void
    {
        $f = $this->setUpFixture();

        // 1. Guru 1 membuat CP, Materi CP, dan TP dengan 3 slot berurutan
        $this->actingAs($f['uGuru1'])->post('/guru/perangkat-pembelajaran/cp', [
            'id_mapel' => $f['mapel']->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'fase' => 'F',
            'kode_cp' => 'CP-1',
            'judul_cp' => 'Routing & Switching',
            'deskripsi_cp' => 'Peserta didik mampu merancang dan mengonfigurasi jaringan.',
        ])->assertRedirect();

        $cp = CurriculumCp::where('id_mapel', $f['mapel']->id_mapel)->firstOrFail();

        // Guru 2 tidak boleh mengubah CP milik Guru 1
        $this->actingAs($f['uGuru2'])->put("/guru/perangkat-pembelajaran/cp/{$cp->id_cp}", [
            'kode_cp' => 'CP-HACK',
            'judul_cp' => 'Hack',
            'deskripsi_cp' => 'Hack',
        ])->assertStatus(403);

        // Tambah Materi CP
        $this->actingAs($f['uGuru1'])->post("/guru/perangkat-pembelajaran/cp/{$cp->id_cp}/materi", [
            'judul_materi' => 'Modul Dasar IPv4',
            'ringkasan' => 'Materi dasar IPv4 dapat dibaca kapan saja.',
        ])->assertRedirect();

        // Tambah TP dengan 3 slot
        $this->actingAs($f['uGuru1'])->post("/guru/perangkat-pembelajaran/cp/{$cp->id_cp}/tp", [
            'kode_tp' => 'TP-1.1',
            'deskripsi_tp' => 'Mengonfigurasi routing statik',
            'kriteria_ketercapaian' => 'Koneksi antar router berhasil 100%',
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 3,
        ])->assertRedirect();

        $tp = LearningObjective::where('id_cp', $cp->id_cp)->firstOrFail();
        $this->assertEquals(3, $tp->slots()->count());

        // Publikasikan Slot 1 (Formatif Prasyarat), Slot 2 (Sumatif Tugas), Slot 3 (Sumatif Ulangan Harian) ke kelas 1
        $this->actingAs($f['uGuru1'])->post("/guru/perangkat-pembelajaran/tp/{$tp->id_tp}/slots", [
            'target_class_ids' => [$f['kelas1']->id_kelas],
            'slots' => [
                [
                    'judul' => 'Tugas 1 (Latihan Formatif)',
                    'fungsi_asesmen' => 'FORMATIF',
                    'jenis_kegiatan' => 'TUGAS',
                    'bentuk_bukti' => 'UPLOAD_FILE',
                    'wajib_urut' => true,
                    'class_status' => 'AKTIF',
                    'has_deadline' => true,
                    'deadline' => now()->addDays(5)->toDateTimeString(),
                ],
                [
                    'judul' => 'Tugas 2 (Praktik Sumatif)',
                    'fungsi_asesmen' => 'SUMATIF',
                    'jenis_kegiatan' => 'PROJECT',
                    'bentuk_bukti' => 'UPLOAD_FILE',
                    'wajib_urut' => true,
                    'class_status' => 'AKTIF',
                    'has_deadline' => true,
                    'deadline' => now()->addDays(7)->toDateTimeString(),
                ],
                [
                    'judul' => 'Ulangan Harian TP-1.1',
                    'fungsi_asesmen' => 'SUMATIF',
                    'jenis_kegiatan' => 'ULANGAN_HARIAN',
                    'bentuk_bukti' => 'UPLOAD_FILE',
                    'wajib_urut' => true,
                    'class_status' => 'AKTIF',
                    'has_deadline' => true,
                    'deadline' => now()->addDays(10)->toDateTimeString(),
                ],
            ],
        ])->assertRedirect();

        $tasks = Assignment::where('id_kelas', $f['kelas1']->id_kelas)
            ->where('id_tp', $tp->id_tp)
            ->orderBy('urutan_tp')
            ->get();
        $this->assertCount(3, $tasks);
        [$t1, $t2, $t3] = [$tasks[0], $tasks[1], $tasks[2]];

        // Route statis /siswa/tugas/riwayat harus 200 (tidak tertimpa /{assignment})
        $this->actingAs($f['uSiswaA'])->get('/siswa/tugas/riwayat')->assertStatus(200);

        // Siswa A mencoba bypass langsung POST submit ke Tugas 2 sebelum Tugas 1 -> HARUS ditolak 422!
        $this->actingAs($f['uSiswaA'])
            ->postJson("/siswa/tugas/{$t2->id_tugas}/submit", [
                'file' => UploadedFile::fake()->create('bypass.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(422);

        // File hilang pada Tugas 1 -> 422 (BUKAN 500!)
        $this->actingAs($f['uSiswaA'])
            ->postJson("/siswa/tugas/{$t1->id_tugas}/submit", [])
            ->assertStatus(422);

        // Ekstensi salah (.exe) pada Tugas 1 -> 422
        $this->actingAs($f['uSiswaA'])
            ->postJson("/siswa/tugas/{$t1->id_tugas}/submit", [
                'file' => UploadedFile::fake()->create('virus.exe', 50),
            ])
            ->assertStatus(422);

        // Siswa A mengumpulkan Tugas 1 secara sah -> Tugas 2 langsung terbuka TANPA menunggu nilai guru!
        $this->actingAs($f['uSiswaA'])
            ->postJson("/siswa/tugas/{$t1->id_tugas}/submit", [
                'file' => UploadedFile::fake()->create('tugas1.pdf', 200, 'application/pdf'),
            ])
            ->assertStatus(200);

        // Siswa B tetap TIDAK bisa mengirim Tugas 2 (pengumpulan Siswa A tidak membuka tugas Siswa B)
        $this->actingAs($f['uSiswaB'])
            ->postJson("/siswa/tugas/{$t2->id_tugas}/submit", [
                'file' => UploadedFile::fake()->create('tugas2_b.pdf', 200, 'application/pdf'),
            ])
            ->assertStatus(422);

        // Guru menolak Tugas 1 milik Siswa A untuk perbaikan -> Tugas 2 TETAP terbuka karena first_submitted_at terjaga!
        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tugas/{$t1->id_tugas}/grade", [
            'id_siswa' => $f['siswaA']->id_siswa,
            'action' => 'REJECT',
            'feedback' => 'Tolong perbaiki lampiran halaman 2.',
        ])->assertStatus(200);

        $this->actingAs($f['uSiswaA'])
            ->postJson("/siswa/tugas/{$t2->id_tugas}/submit", [
                'file' => UploadedFile::fake()->create('tugas2_a.pdf', 200, 'application/pdf'),
            ])
            ->assertStatus(200);

        // Guru memberi dispensasi buka kunci Tugas 2 kepada Siswa B dengan alasan -> Siswa B bisa submit Tugas 2
        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tugas/{$t2->id_tugas}/dispensation", [
            'id_siswa' => $f['siswaB']->id_siswa,
            'alasan' => 'Siswa pindahan baru masuk minggu ini.',
        ])->assertStatus(200);

        $this->actingAs($f['uSiswaB'])
            ->postJson("/siswa/tugas/{$t2->id_tugas}/submit", [
                'file' => UploadedFile::fake()->create('tugas2_b_disp.pdf', 200, 'application/pdf'),
            ])
            ->assertStatus(200);

        // Guru mencoba mengurangi jumlah slot menjadi 1 saat sudah ada pengumpulan -> HARUS ditolak 422 tanpa hapus data!
        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tp/{$tp->id_tp}/slots", [
            'target_class_ids' => [$f['kelas1']->id_kelas],
            'slots' => [
                [
                    'judul' => 'Tugas 1 Saja',
                    'fungsi_asesmen' => 'FORMATIF',
                    'jenis_kegiatan' => 'TUGAS',
                    'bentuk_bukti' => 'UPLOAD_FILE',
                    'wajib_urut' => true,
                    'class_status' => 'AKTIF',
                ],
            ],
        ])->assertStatus(422);
        $this->assertEquals(2, AssignmentSubmission::where('id_tugas', $t2->id_tugas)->count());
    }

    public function test_grading_separates_formative_handles_zero_vs_null_remedial_cross_tp_and_modes(): void
    {
        $f = $this->setUpFixture();

        // Set kebijakan Murni TP & Remedial BATAS_KKTP
        $this->actingAs($f['admin'])->post('/admin/grade-config', [
            'skema_penilaian' => 'MURNI_TP',
            'kebijakan_remedial' => 'BATAS_KKTP',
            'policy_version' => '2026.1-KM',
        ])->assertRedirect();

        $cp = CurriculumCp::create([
            'id_guru' => $f['guru1']->id_guru,
            'id_mapel' => $f['mapel']->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-1',
            'judul_cp' => 'CP Jaringan',
            'deskripsi_cp' => 'Menguasai jaringan komputer.',
        ]);

        $tp1 = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $f['guru1']->id_guru,
            'id_mapel' => $f['mapel']->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1.1',
            'deskripsi_tp' => 'Subnetting IPv4',
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 2,
            'urutan' => 1,
        ]);

        $tp2 = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $f['guru1']->id_guru,
            'id_mapel' => $f['mapel']->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1.2',
            'deskripsi_tp' => 'Routing Statik',
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 1,
            'urutan' => 2,
        ]);

        // 1. Tugas Formatif pada TP-1 (nilai 100) -> HARUS 0% terhadap Nilai TP-1!
        $tFormatif = Assignment::create([
            'id_mapel' => $f['mapel']->id_mapel,
            'id_kelas' => $f['kelas1']->id_kelas,
            'id_guru' => $f['guru1']->id_guru,
            'id_tp' => $tp1->id_tp,
            'urutan_tp' => 1,
            'judul' => 'Latihan Formatif 1',
            'fungsi_asesmen' => 'FORMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'INPUT_GURU',
            'deadline' => now()->addDays(5),
            'status' => 'AKTIF',
        ]);

        // 2. Tugas Sumatif 1 pada TP-1 (Siswa A diberi nilai sah 0!)
        $tSum1 = Assignment::create([
            'id_mapel' => $f['mapel']->id_mapel,
            'id_kelas' => $f['kelas1']->id_kelas,
            'id_guru' => $f['guru1']->id_guru,
            'id_tp' => $tp1->id_tp,
            'urutan_tp' => 2,
            'judul' => 'Tugas Sumatif 1',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'INPUT_GURU',
            'deadline' => now()->addDays(5),
            'status' => 'AKTIF',
        ]);

        // 3. Ulangan Harian TP-1 (Sumatif ke-2 pada TP-1)
        $tUh1 = Assignment::create([
            'id_mapel' => $f['mapel']->id_mapel,
            'id_kelas' => $f['kelas1']->id_kelas,
            'id_guru' => $f['guru1']->id_guru,
            'id_tp' => $tp1->id_tp,
            'urutan_tp' => 3,
            'judul' => 'Ulangan Harian TP-1',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'ULANGAN_HARIAN',
            'bentuk_bukti' => 'INPUT_GURU',
            'deadline' => now()->addDays(5),
            'status' => 'AKTIF',
        ]);

        // 4. Ulangan Harian Lintas TP (mengukur TP-1 & TP-2 dengan skor per TP terpisah!)
        $this->actingAs($f['uGuru1'])->post('/guru/perangkat-pembelajaran/cross-tp', [
            'id_mapel' => $f['mapel']->id_mapel,
            'id_kelas' => $f['kelas1']->id_kelas,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'judul' => 'UH Gabungan TP-1 & TP-2',
            'bentuk_bukti' => 'INPUT_GURU',
            'status' => 'AKTIF',
            'has_deadline' => false,
            'tp_ids' => [$tp1->id_tp, $tp2->id_tp],
        ])->assertRedirect();

        $tCrossUh = Assignment::where('is_cross_tp', true)->firstOrFail();

        // Nilai Siswa A:
        // - Formatif = 100 (TIDAK boleh masuk Nilai TP!)
        // - Sumatif 1 = 0 (nilai 0 sah HARUS dihitung!)
        // - UH TP-1 = 80
        // - UH Lintas TP: skor TP-1 = 70, skor TP-2 = 60 (lalu TP-2 diremedial / nilai awal 60)
        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tugas/{$tFormatif->id_tugas}/grade", [
            'id_siswa' => $f['siswaA']->id_siswa,
            'action' => 'GRADE',
            'nilai' => 100,
        ])->assertStatus(200);

        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tugas/{$tSum1->id_tugas}/grade", [
            'id_siswa' => $f['siswaA']->id_siswa,
            'action' => 'GRADE',
            'nilai' => 0,
        ])->assertStatus(200);

        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tugas/{$tUh1->id_tugas}/grade", [
            'id_siswa' => $f['siswaA']->id_siswa,
            'action' => 'GRADE',
            'nilai' => 80,
        ])->assertStatus(200);

        // Sebelum UH Lintas TP dinilai, Siswa A di TP-1 = (0 + 80)/2 = 40.0 (dan berstatus Sementara karena UH Lintas TP belum dinilai!)
        $grading = app(GradingService::class);
        $matrixBefore = $grading->calculateClassTpMatrix($f['kelas1']->id_kelas, $f['mapel']->id_mapel);
        $stABefore = $matrixBefore['students'][$f['siswaA']->id_siswa];
        $tp1RowBefore = collect($stABefore['tps'])->firstWhere('id_tp', $tp1->id_tp);
        $tp2RowBefore = collect($stABefore['tps'])->firstWhere('id_tp', $tp2->id_tp);

        $this->assertEquals(40.0, $tp1RowBefore['nilai']);
        $this->assertFalse($tp1RowBefore['is_final']);
        $this->assertEquals('Sementara', $tp1RowBefore['label_kelengkapan']);
        $this->assertNull($tp2RowBefore['nilai']); // Kosong != 0!

        // Nilai UH Lintas TP dengan skor per TP berbeda (TP-1 = 70, TP-2 = 90)
        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tugas/{$tCrossUh->id_tugas}/grade", [
            'id_siswa' => $f['siswaA']->id_siswa,
            'action' => 'GRADE',
            'tp_scores' => [
                ['id_tp' => $tp1->id_tp, 'nilai' => 70],
                ['id_tp' => $tp2->id_tp, 'nilai' => 90],
            ],
        ])->assertStatus(200);

        // Remedial pada Tugas Sumatif 1 (awal = 0, remedial = 85 -> dengan kebijakan BATAS_KKTP=75, skor efektif = 75!)
        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tugas/{$tSum1->id_tugas}/grade", [
            'id_siswa' => $f['siswaA']->id_siswa,
            'action' => 'REMEDIAL',
            'nilai_remedial' => 85,
            'catatan_remedial' => 'Tuntas setelah pendampingan subnetting.',
        ])->assertStatus(200);

        // Sekarang TP-1 = (75 + 80 + 70) / 3 = 75.0 (Final!), TP-2 = 90.0 (Final!)
        // Rata-rata Mapel (Mode MURNI_TP) = (75 + 90) / 2 = 82.5 -> Nilai Rapor = 83
        $endGrades = $grading->calculateEndSemesterGrades($f['kelas1']->id_kelas, $f['mapel']->id_mapel);
        $stAEnd = collect($endGrades['students'])->firstWhere('id_siswa', $f['siswaA']->id_siswa);
        $this->assertEquals(82.5, $stAEnd['rata_tp']);
        $this->assertEquals(83, $stAEnd['nilai_rapor']);
        $this->assertTrue($stAEnd['is_final']);

        // Ubah ke Mode Kombinasi (70% Rata-rata TP + 30% SAS), beri SAS = 100 -> 82.5*0.7 + 100*0.3 = 87.75 -> 88
        $this->actingAs($f['admin'])->post('/admin/grade-config', [
            'skema_penilaian' => 'KOMBINASI_TP_SAS',
            'kebijakan_remedial' => 'BATAS_KKTP',
            'mid' => ['bobot_sumatif_tp' => 70, 'bobot_sts' => 30],
            'end' => ['bobot_sumatif_tp' => 70, 'bobot_sts' => 0, 'bobot_sas' => 30],
        ])->assertRedirect();

        $bab = Bab::create(['id_mapel' => $f['mapel']->id_mapel, 'nama_bab' => 'Bab 1', 'urutan' => 1, 'semester' => 'GANJIL']);
        $sas = Assessment::create([
            'id_bab' => $bab->id_bab,
            'id_kelas' => $f['kelas1']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'id_guru' => $f['guru1']->id_guru,
            'nama_asesmen' => 'SAS Ganjil',
            'kategori' => 'SUMATIF',
            'bentuk_asesmen' => 'SAS',
            'tanggal' => now()->toDateString(),
            'status' => 'SELESAI',
            'semester' => 'GANJIL',
        ]);
        StudentAssessmentScore::create(['id_assessment' => $sas->id_assessment, 'id_siswa' => $f['siswaA']->id_siswa, 'nilai' => 100]);

        $endCombo = $grading->calculateEndSemesterGrades($f['kelas1']->id_kelas, $f['mapel']->id_mapel);
        $stACombo = collect($endCombo['students'])->firstWhere('id_siswa', $f['siswaA']->id_siswa);
        $this->assertEquals(88, $stACombo['nilai_rapor']);
    }

    public function test_monitoring_authorization_export_and_report_card_locking(): void
    {
        $f = $this->setUpFixture();

        // 1. Wali kelas (guru1 -> wali kelas1) dapat akses monitoring & export kelas perwaliannya
        $this->actingAs($f['uGuru1'])->get('/walikelas/monitoring-pembelajaran')->assertStatus(200);
        $this->actingAs($f['uGuru1'])->get('/walikelas/monitoring-pembelajaran/export')->assertStatus(200);

        // 2. Admin Kurikulum dengan cakupan terbatas hanya pada kelas1
        $scopedAdmin = User::create([
            'name' => 'Koordinator Tingkat XI',
            'email' => 'coord_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
            'can_monitor_curriculum' => true,
            'monitoring_class_ids' => [$f['kelas1']->id_kelas],
        ]);

        // Boleh akses kelas1 (layar & export), DITOLAK (403) bila memaksa filter kelas2!
        $this->actingAs($scopedAdmin)->get("/admin/monitoring-pembelajaran?id_kelas={$f['kelas1']->id_kelas}")->assertStatus(200);
        $this->actingAs($scopedAdmin)->get("/admin/monitoring-pembelajaran?id_kelas={$f['kelas2']->id_kelas}")->assertStatus(403);
        $this->actingAs($scopedAdmin)->get("/admin/monitoring-pembelajaran/export?id_kelas={$f['kelas2']->id_kelas}")->assertStatus(403);

        // Admin tanpa izin monitoring kurikulum -> 403
        $nonKurikulumAdmin = User::create([
            'name' => 'Admin Non Kurikulum',
            'email' => 'nonk_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
            'can_monitor_curriculum' => false,
        ]);
        $this->actingAs($nonKurikulumAdmin)->get('/admin/monitoring-pembelajaran')->assertStatus(403);

        // 3. Penguncian Rapor & Pembukaan Kunci dengan Alasan
        ReportCard::create([
            'id_siswa' => $f['siswaA']->id_siswa,
            'id_class_subject' => $f['cs1']->id_class_subject,
            'nilai_sas' => 85,
            'nilai_akhir' => 85,
            'deskripsi_capaian' => 'Capaian sangat baik.',
            'status_kelengkapan' => 'LENGKAP',
            'status_approval' => 'DITINJAU',
        ]);

        // Admin mengunci rapor
        $this->actingAs($f['admin'])->post('/admin/rapor/approval', [
            'id_kelas' => $f['kelas1']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'action' => 'DIKUNCI',
        ])->assertRedirect();

        $this->assertEquals('DIKUNCI', ReportCard::where('id_class_subject', $f['cs1']->id_class_subject)->first()->status_approval);

        // Guru tidak bisa mengedit rapor yang sudah DIKUNCI
        $this->actingAs($f['uGuru1'])->post('/guru/nilai-akhir/rapor', [
            'id_kelas' => $f['kelas1']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'submit_action' => 'DRAFT',
            'records' => [
                ['id_siswa' => $f['siswaA']->id_siswa, 'deskripsi_capaian' => 'Coba ubah saat terkunci'],
            ],
        ])->assertSessionHas('error');

        // Admin membuka kunci disertai alasan -> status kembali DRAFT dan alasan tersimpan
        $this->actingAs($f['admin'])->post('/admin/rapor/approval', [
            'id_kelas' => $f['kelas1']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'action' => 'BUKA_KUNCI',
            'unlock_reason' => 'Revisi nilai remedial susulan sesuai berita acara.',
        ])->assertRedirect();

        $reopened = ReportCard::where('id_class_subject', $f['cs1']->id_class_subject)->first();
        $this->assertEquals('DRAFT', $reopened->status_approval);
        $this->assertStringContainsString('Revisi nilai remedial', $reopened->unlock_reason);
    }

    public function test_kbm_assign_and_create_task_deadline_presets_late_submit_and_student_dashboard(): void
    {
        $f = $this->setUpFixture();

        // Buat CP & TP dengan 1 slot DRAFT (belum ditugaskan -> tidak boleh muncul di Dashboard Siswa!)
        $cp = CurriculumCp::create([
            'id_guru' => $f['guru1']->id_guru,
            'id_mapel' => $f['mapel']->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'CP-KBM',
            'judul_cp' => 'CP KBM Aktif',
            'deskripsi_cp' => 'Uraian CP.',
        ]);

        $tp = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $f['guru1']->id_guru,
            'id_mapel' => $f['mapel']->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-KBM-1',
            'deskripsi_tp' => 'Membuat topologi jaringan',
            'target_penilaian_sumatif' => 1,
            'urutan' => 1,
        ]);

        $slot1 = \App\Models\TpAssessmentSlot::create([
            'id_tp' => $tp->id_tp,
            'urutan' => 1,
            'judul' => 'Tugas 1 Topologi',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'UPLOAD_FILE',
            'wajib_urut' => true,
        ]);

        // Buat sesi KBM aktif
        $sesi = \App\Models\KbmSession::create([
            'tanggal' => now()->toDateString(),
            'id_kelas' => $f['kelas1']->id_kelas,
            'id_mapel' => $f['mapel']->id_mapel,
            'id_guru_terjadwal' => $f['guru1']->id_guru,
            'id_guru_aktual' => $f['guru1']->id_guru,
            'status_sesi' => 'AKTIF',
            'status_guru' => 'HADIR',
            'mode_sesi' => 'SIMPLE',
            'jumlah_jp' => 2,
        ]);

        // Sebelum ditugaskan -> Dashboard Siswa memiliki 0 activeAssignments
        $this->actingAs($f['uSiswaA'])->get('/siswa/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->has('activeAssignments', 0));

        // 1. Guru menugaskan Slot 1 langsung dari Sesi KBM Aktif dengan preset HARI_INI & allow_late_submit=true
        $this->actingAs($f['uGuru1'])->post("/guru/sesi-kbm/{$sesi->id}/tugaskan-slot", [
            'id_slot' => $slot1->id_slot,
            'deadline_mode' => 'HARI_INI',
            'allow_late_submit' => true,
        ])->assertRedirect();

        $task1 = Assignment::where('id_slot', $slot1->id_slot)->where('id_kelas', $f['kelas1']->id_kelas)->firstOrFail();
        $this->assertEquals('AKTIF', $task1->status);
        $this->assertEquals('HARI_INI', $task1->deadline_mode);
        $this->assertTrue($task1->has_deadline);
        $this->assertTrue($task1->allow_late_submit);

        // Sekarang muncul di Dashboard Siswa!
        $this->actingAs($f['uSiswaA'])->get('/siswa/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->has('activeAssignments', 1)
                ->where('activeAssignments.0.judul', 'Tugas 1 Topologi')
                ->where('activeAssignments.0.deadline_mode', 'HARI_INI')
            );

        // Simulasikan lewat tenggat dengan allow_late_submit=true -> Siswa A tetap boleh kumpul & tercatat is_late=true!
        $task1->update(['deadline' => now()->subHours(2)]);
        $this->actingAs($f['uSiswaA'])->postJson("/siswa/tugas/{$task1->id_tugas}/submit", [
            'file' => UploadedFile::fake()->create('telat_tapi_kumpul.pdf', 100, 'application/pdf'),
        ])->assertStatus(200);

        $sub1 = AssignmentSubmission::where('id_tugas', $task1->id_tugas)->where('id_siswa', $f['siswaA']->id_siswa)->firstOrFail();
        $this->assertTrue($sub1->is_late);

        // Guru langsung menilai kiriman tersebut -> Nilai TP-KBM-1 terisi 88!
        $this->actingAs($f['uGuru1'])->postJson("/guru/perangkat-pembelajaran/tugas/{$task1->id_tugas}/grade", [
            'id_siswa' => $f['siswaA']->id_siswa,
            'action' => 'GRADE',
            'nilai' => 88,
            'feedback' => 'Bagus, lain kali kumpulkan tepat waktu.',
        ])->assertStatus(200);

        // 2. Guru membuat Tugas Proyek baru langsung dari Sesi KBM dengan preset TANGGAL & kunci tegas (allow_late_submit=false)
        $this->actingAs($f['uGuru1'])->post("/guru/sesi-kbm/{$sesi->id}/buat-tugas-tp", [
            'id_tp' => $tp->id_tp,
            'judul' => 'Proyek Jaringan Minggu Depan',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'PROJECT',
            'bentuk_bukti' => 'UPLOAD_FILE',
            'deadline_mode' => 'TANGGAL',
            'deadline' => now()->subMinute()->toDateTimeString(),
            'allow_late_submit' => false,
        ])->assertRedirect();

        $task2 = Assignment::where('judul', 'Proyek Jaringan Minggu Depan')->firstOrFail();
        $this->assertEquals(2, $task2->urutan_tp);
        $this->assertFalse($task2->allow_late_submit);

        // Karena allow_late_submit=false dan sudah lewat 1 menit -> ditolak tegas 422!
        $this->actingAs($f['uSiswaA'])->postJson("/siswa/tugas/{$task2->id_tugas}/submit", [
            'file' => UploadedFile::fake()->create('proyek_telat.pdf', 100, 'application/pdf'),
        ])->assertStatus(422);
    }
}
