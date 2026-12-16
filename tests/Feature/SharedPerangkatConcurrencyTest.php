<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Clas;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharedPerangkatConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private string $token = 'shared-token-test-999';

    private function seedOpenPortal(): array
    {
        AppSetting::current()->update([
            'academic_year' => '2026/2027',
            'active_semester' => 'GANJIL',
            'allow_global_cp_tp_edit' => true,
            'shared_cp_tp_token' => $this->token,
        ]);

        $subject = Subject::create([
            'nama_mapel' => 'Dasar Teknik Jaringan',
            'kategori_mapel' => 'Kejuruan',
            'tingkat' => 'X',
            'kkm' => 75,
            'is_active' => true,
        ]);

        $guruA = Teacher::create(['nama_guru' => 'Guru A', 'kode_guru' => 701, 'is_active' => true]);
        $guruB = Teacher::create(['nama_guru' => 'Guru B', 'kode_guru' => 702, 'is_active' => true]);

        return [$subject, $guruA, $guruB];
    }

    public function test_optimistic_lock_prevents_silent_overwrite_on_cp_fase_elemen_and_tp(): void
    {
        [$subject, $guruA, $guruB] = $this->seedOpenPortal();

        $subject->update(['cp_fase_umum' => 'Versi Awal']);
        $staleSubjectVersion = $subject->fresh()->updated_at->toIso8601String();

        // Guru A menyimpan CP Umum Fase lebih dulu (pastikan timestamp berubah)
        $this->travel(2)->seconds();
        $this->post("/pengisian-bersama/{$this->token}/cp-fase", [
            'id_mapel' => $subject->id_mapel,
            'cp_fase_umum' => 'Versi Guru A',
            'expected_updated_at' => $staleSubjectVersion,
        ])->assertRedirect();

        $this->assertSame('Versi Guru A', $subject->fresh()->cp_fase_umum);

        // Guru B mencoba menyimpan dengan versi lama -> ditolak conflict, data Guru A aman
        $this->post("/pengisian-bersama/{$this->token}/cp-fase", [
            'id_mapel' => $subject->id_mapel,
            'cp_fase_umum' => 'Timpaan Guru B',
            'expected_updated_at' => $staleSubjectVersion,
        ])->assertSessionHasErrors('conflict');

        $this->assertSame('Versi Guru A', $subject->fresh()->cp_fase_umum);

        // Buat Elemen + TP lalu uji optimistic lock pada updateCp & updateTp
        $this->post("/pengisian-bersama/{$this->token}/cp", [
            'id_mapel' => $subject->id_mapel,
            'id_guru' => $guruA->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'EL-1',
            'elemen' => 'Elemen Awal',
            'deskripsi_cp' => 'Deskripsi awal',
        ])->assertRedirect();

        $cp = CurriculumCp::firstOrFail();
        $staleCpVer = $cp->updated_at->toIso8601String();

        $this->travel(2)->seconds();
        $this->put("/pengisian-bersama/{$this->token}/cp/{$cp->id_cp}", [
            'id_guru' => $guruA->id_guru,
            'kode_cp' => 'EL-1',
            'elemen' => 'Elemen Revisi A',
            'deskripsi_cp' => 'Deskripsi revisi A',
            'expected_updated_at' => $staleCpVer,
        ])->assertRedirect();

        $this->put("/pengisian-bersama/{$this->token}/cp/{$cp->id_cp}", [
            'id_guru' => $guruB->id_guru,
            'kode_cp' => 'EL-1',
            'elemen' => 'Timpaan Elemen B',
            'deskripsi_cp' => 'Timpaan B',
            'expected_updated_at' => $staleCpVer,
        ])->assertSessionHasErrors('conflict');

        $this->assertSame('Elemen Revisi A', $cp->fresh()->elemen);

        $this->post("/pengisian-bersama/{$this->token}/cp/{$cp->id_cp}/tp", [
            'id_guru' => $guruA->id_guru,
            'kode_tp' => 'TP-1',
            'deskripsi_tp' => 'TP Awal',
            'batas_kktp' => 75,
            'target_penilaian_sumatif' => 1,
        ])->assertRedirect();

        $tp = LearningObjective::firstOrFail();
        $staleTpVer = $tp->updated_at->toIso8601String();

        $this->travel(2)->seconds();
        $this->put("/pengisian-bersama/{$this->token}/tp/{$tp->id_tp}", [
            'id_guru' => $guruA->id_guru,
            'kode_tp' => 'TP-1',
            'deskripsi_tp' => 'TP Revisi A',
            'batas_kktp' => 78,
            'target_penilaian_sumatif' => 1,
            'expected_updated_at' => $staleTpVer,
        ])->assertRedirect();

        $this->put("/pengisian-bersama/{$this->token}/tp/{$tp->id_tp}", [
            'id_guru' => $guruB->id_guru,
            'kode_tp' => 'TP-1',
            'deskripsi_tp' => 'Timpaan TP B',
            'batas_kktp' => 80,
            'target_penilaian_sumatif' => 1,
            'expected_updated_at' => $staleTpVer,
        ])->assertSessionHasErrors('conflict');

        $this->assertSame('TP Revisi A', $tp->fresh()->deskripsi_tp);
    }

    public function test_duplicate_codes_are_rejected_while_distinct_parallel_entries_succeed(): void
    {
        [$subject, $guruA, $guruB] = $this->seedOpenPortal();

        // Guru A buat EL-1, Guru B coba buat el-1 (duplikat) -> ditolak; EL-2 -> sukses
        $this->post("/pengisian-bersama/{$this->token}/cp", [
            'id_mapel' => $subject->id_mapel,
            'id_guru' => $guruA->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'EL-1',
            'elemen' => 'Elemen Satu',
            'deskripsi_cp' => 'Uraian 1',
        ])->assertRedirect();

        $this->post("/pengisian-bersama/{$this->token}/cp", [
            'id_mapel' => $subject->id_mapel,
            'id_guru' => $guruB->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'el-1',
            'elemen' => 'Elemen Duplikat',
            'deskripsi_cp' => 'Uraian dup',
        ])->assertSessionHasErrors('kode_cp');

        $this->post("/pengisian-bersama/{$this->token}/cp", [
            'id_mapel' => $subject->id_mapel,
            'id_guru' => $guruB->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'EL-2',
            'elemen' => 'Elemen Dua',
            'deskripsi_cp' => 'Uraian 2',
        ])->assertRedirect();

        $this->assertEquals(2, CurriculumCp::where('id_mapel', $subject->id_mapel)->count());

        $cp1 = CurriculumCp::where('kode_cp', 'EL-1')->firstOrFail();

        // Guru A buat TP-1, Guru B coba tp-1 -> ditolak; TP-2 -> sukses
        $this->post("/pengisian-bersama/{$this->token}/cp/{$cp1->id_cp}/tp", [
            'id_guru' => $guruA->id_guru,
            'kode_tp' => 'TP-1',
            'deskripsi_tp' => 'TP 1',
            'target_penilaian_sumatif' => 1,
        ])->assertRedirect();

        $this->post("/pengisian-bersama/{$this->token}/cp/{$cp1->id_cp}/tp", [
            'id_guru' => $guruB->id_guru,
            'kode_tp' => 'tp-1',
            'deskripsi_tp' => 'TP Duplikat',
            'target_penilaian_sumatif' => 1,
        ])->assertSessionHasErrors('kode_tp');

        $this->post("/pengisian-bersama/{$this->token}/cp/{$cp1->id_cp}/tp", [
            'id_guru' => $guruB->id_guru,
            'kode_tp' => 'TP-2',
            'deskripsi_tp' => 'TP 2',
            'target_penilaian_sumatif' => 1,
        ])->assertRedirect();

        $this->assertEquals(2, LearningObjective::where('id_cp', $cp1->id_cp)->count());
    }

    public function test_deleted_record_actions_return_graceful_redirect_and_cross_tp_submissions_block_delete(): void
    {
        [$subject, $guruA] = $this->seedOpenPortal();

        // Aksi terhadap ID yang sudah dihapus tidak memicu 404 mentah
        $this->put("/pengisian-bersama/{$this->token}/cp/999999", [
            'kode_cp' => 'EL-X',
            'elemen' => 'Hilang',
            'deskripsi_cp' => 'Hilang',
        ])->assertRedirect()->assertSessionHas('error');

        $this->delete("/pengisian-bersama/{$this->token}/cp/999999")
            ->assertRedirect()->assertSessionHas('error');

        $this->delete("/pengisian-bersama/{$this->token}/tp/999999")
            ->assertRedirect()->assertSessionHas('error');

        // Jika TP dipakai di ulangan lintas TP yang sudah ada kiriman siswa -> tidak boleh dihapus
        $kelas = Clas::create(['nama_kelas' => 'X TKJ 1', 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $student = Student::create(['nis' => '88001', 'nama_siswa' => 'Murid Cross TP', 'id_kelas' => $kelas->id_kelas]);

        $cp = CurriculumCp::create([
            'id_guru' => $guruA->id_guru,
            'id_mapel' => $subject->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_cp' => 'EL-1',
            'judul_cp' => 'Elemen',
            'deskripsi_cp' => 'Desc',
            'urutan' => 1,
            'status' => 'AKTIF',
            'is_global' => true,
        ]);

        $tp = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $guruA->id_guru,
            'id_mapel' => $subject->id_mapel,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'kode_tp' => 'TP-1',
            'deskripsi_tp' => 'TP',
            'urutan' => 1,
            'status_tp' => 'AKTIF',
            'is_global' => true,
        ]);

        $crossAssignment = Assignment::create([
            'id_mapel' => $subject->id_mapel,
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guruA->id_guru,
            'judul' => 'UH Gabungan',
            'tipe' => 'HARIAN',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'ULANGAN_HARIAN',
            'bentuk_bukti' => 'INPUT_GURU',
            'is_cross_tp' => true,
            'has_deadline' => false,
            'status' => 'AKTIF',
        ]);
        $crossAssignment->mappedTps()->sync([$tp->id_tp]);

        AssignmentSubmission::create([
            'id_tugas' => $crossAssignment->id_tugas,
            'id_siswa' => $student->id_siswa,
            'file_path' => '',
            'file_name' => 'Penilaian Guru',
            'file_type' => 'text/plain',
            'file_size' => 0,
            'status' => 'DINILAI',
            'nilai' => 85,
            'submitted_at' => now(),
            'first_submitted_at' => now(),
        ]);

        $this->delete("/pengisian-bersama/{$this->token}/tp/{$tp->id_tp}")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('learning_objectives', ['id_tp' => $tp->id_tp]);
    }
}
