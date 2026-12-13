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
use App\Models\Timetable;
use App\Models\TpAssessmentSlot;
use App\Services\CpTpLearningService;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CpTpScopeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_prerequisite_ignores_assignments_from_other_period_teacher_and_slot(): void
    {
        [$kelas, $mapel, $guru, $siswa] = $this->baseRecords('prerequisite');
        $guruLain = Teacher::create(['nama_guru' => 'Guru Lain ' . uniqid(), 'source' => 'MANUAL', 'is_active' => true]);

        $cp = $this->cp($guru->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'CP-PREQ');
        $tp = $this->tp($cp, $guru->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'TP-PREQ');
        $slot1 = $this->slot($tp->id_tp, 1, 'Prasyarat yang benar');
        $slot2 = $this->slot($tp->id_tp, 2, 'Kegiatan kedua');
        $wrongSlot = $this->slot($tp->id_tp, 3, 'Slot yang tidak relevan');
        $foreignSlot = $this->slot($tp->id_tp, 4, 'Slot periode/guru lain');

        $current = $this->assignment($kelas->id_kelas, $mapel->id_mapel, $guru->id_guru, $tp->id_tp, $slot2->id_slot, 2, '2026/2027', 'GANJIL', 'AKTIF');
        $validPrior = $this->assignment($kelas->id_kelas, $mapel->id_mapel, $guru->id_guru, $tp->id_tp, $slot1->id_slot, 1, '2026/2027', 'GANJIL', 'AKTIF');
        $foreignPrior = $this->assignment($kelas->id_kelas, $mapel->id_mapel, $guruLain->id_guru, $tp->id_tp, $foreignSlot->id_slot, 1, '2025/2026', 'GENAP', 'AKTIF');
        $wrongSlotPrior = $this->assignment($kelas->id_kelas, $mapel->id_mapel, $guru->id_guru, $tp->id_tp, $wrongSlot->id_slot, 1, '2026/2027', 'GANJIL', 'AKTIF');

        foreach ([$validPrior, $foreignPrior] as $submittedPrior) {
            AssignmentSubmission::create([
                'id_tugas' => $submittedPrior->id_tugas,
                'id_siswa' => $siswa->id_siswa,
                'file_path' => 'test.pdf',
                'file_name' => 'test.pdf',
                'file_type' => 'application/pdf',
                'file_size' => 10,
                'submitted_at' => now(),
                'first_submitted_at' => now(),
                'status' => 'TERKIRIM',
            ]);
        }

        $result = app(CpTpLearningService::class)->checkPrerequisite($current, $siswa->id_siswa, $kelas->id_kelas);

        $this->assertTrue($result['unlocked']);
        $this->assertNull($result['blocking_assignment_id']);
        $this->assertNull($result['reason']);
    }

    public function test_class_tp_matrix_uses_exact_period_and_allocated_teacher_device_only(): void
    {
        [$kelas, $mapel, $guru] = $this->baseRecords('matrix');
        $guruLain = Teacher::create(['nama_guru' => 'Guru Matrix Lain ' . uniqid(), 'source' => 'MANUAL', 'is_active' => true]);
        ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 2,
            'id_guru_mutlak' => $guru->id_guru,
            'source' => 'MANUAL',
        ]);

        $cpBenar = $this->cp($guru->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'CP-BENAR');
        $tpBenar = $this->tp($cpBenar, $guru->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'TP-BENAR');
        $this->slot($tpBenar->id_tp, 1, 'Slot benar');

        $cpGuruLain = $this->cp($guruLain->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'CP-GURU-LAIN');
        $tpGuruLain = $this->tp($cpGuruLain, $guruLain->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'TP-GURU-LAIN');
        $this->slot($tpGuruLain->id_tp, 1, 'Slot guru lain');

        $cpTahunLain = $this->cp($guru->id_guru, $mapel->id_mapel, '2025/2026', 'GANJIL', 'CP-TAHUN-LAIN');
        $tpTahunLain = $this->tp($cpTahunLain, $guru->id_guru, $mapel->id_mapel, '2025/2026', 'GANJIL', 'TP-TAHUN-LAIN');
        $this->slot($tpTahunLain->id_tp, 1, 'Slot tahun lain');

        $matrix = app(GradingService::class)->calculateClassTpMatrix(
            $kelas->id_kelas,
            $mapel->id_mapel,
            '2026/2027',
            'GANJIL'
        );

        $this->assertSame([$cpBenar->id_cp], $matrix['cps']->pluck('id_cp')->all());
        $this->assertSame([$tpBenar->id_tp], collect($matrix['tps'])->pluck('id_tp')->all());
    }

    public function test_class_tp_matrix_uses_authorized_timetable_teacher_without_mixing_teachers(): void
    {
        [$kelas, $mapel, $guru] = $this->baseRecords('matrix-timetable');
        $guruLain = Teacher::create(['nama_guru' => 'Guru Timetable Lain ' . uniqid(), 'source' => 'MANUAL', 'is_active' => true]);
        $allocation = ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 2,
            'id_guru_mutlak' => null,
            'source' => 'MANUAL',
        ]);
        foreach ([$guru, $guruLain] as $index => $timetableTeacher) {
            Timetable::create([
                'id_class_subject' => $allocation->id_class_subject,
                'hari' => $index === 0 ? 'Senin' : 'Selasa',
                'jam_ke' => $index + 1,
                'id_guru' => $timetableTeacher->id_guru,
                'source' => 'MANUAL',
            ]);
        }

        $cpBenar = $this->cp($guru->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'CP-TIMETABLE-BENAR');
        $tpBenar = $this->tp($cpBenar, $guru->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'TP-TIMETABLE-BENAR');
        $this->slot($tpBenar->id_tp, 1, 'Slot timetable benar');

        $cpGuruLain = $this->cp($guruLain->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'CP-TIMETABLE-LAIN');
        $tpGuruLain = $this->tp($cpGuruLain, $guruLain->id_guru, $mapel->id_mapel, '2026/2027', 'GANJIL', 'TP-TIMETABLE-LAIN');
        $this->slot($tpGuruLain->id_tp, 1, 'Slot timetable lain');

        $matrix = app(GradingService::class)->calculateClassTpMatrix(
            $kelas->id_kelas,
            $mapel->id_mapel,
            '2026/2027',
            'GANJIL',
            null,
            $guru->id_guru
        );

        $this->assertSame([$cpBenar->id_cp], $matrix['cps']->pluck('id_cp')->all());
        $this->assertSame([$tpBenar->id_tp], collect($matrix['tps'])->pluck('id_tp')->all());
    }

    private function baseRecords(string $suffix): array
    {
        $teacher = Teacher::create(['nama_guru' => 'Guru ' . $suffix . ' ' . uniqid(), 'source' => 'MANUAL', 'is_active' => true]);
        $class = Clas::create(['nama_kelas' => 'Kelas ' . $suffix . ' ' . uniqid(), 'shift_operasional' => 'PAGI', 'source' => 'MANUAL']);
        $subject = Subject::create(['nama_mapel' => 'Mapel ' . $suffix . ' ' . uniqid(), 'kategori_mapel' => 'Umum', 'kkm' => 75, 'source' => 'MANUAL']);
        $student = Student::create([
            'nis' => 'N' . random_int(10000000, 99999999),
            'nisn' => 'S' . random_int(10000000, 99999999),
            'nama_siswa' => 'Siswa Scope',
            'id_kelas' => $class->id_kelas,
        ]);

        return [$class, $subject, $teacher, $student];
    }

    private function cp(int $guru, int $mapel, string $year, string $semester, string $code): CurriculumCp
    {
        return CurriculumCp::create([
            'id_guru' => $guru,
            'id_mapel' => $mapel,
            'academic_year' => $year,
            'semester' => $semester,
            'kode_cp' => $code . '-' . uniqid(),
            'judul_cp' => $code,
            'deskripsi_cp' => $code,
            'urutan' => 1,
            'status' => 'AKTIF',
        ]);
    }

    private function tp(CurriculumCp $cp, int $guru, int $mapel, string $year, string $semester, string $code): LearningObjective
    {
        return LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $guru,
            'id_mapel' => $mapel,
            'academic_year' => $year,
            'semester' => $semester,
            'kode_tp' => $code . '-' . uniqid(),
            'deskripsi_tp' => $code,
            'urutan' => 1,
            'target_penilaian_sumatif' => 1,
            'status_tp' => 'AKTIF',
        ]);
    }

    private function slot(int $tp, int $sequence, string $title): TpAssessmentSlot
    {
        return TpAssessmentSlot::create([
            'id_tp' => $tp,
            'urutan' => $sequence,
            'judul' => $title,
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'UPLOAD_FILE',
            'wajib_urut' => true,
            'max_file_mb' => 20,
            'allowed_ext' => ['pdf'],
        ]);
    }

    private function assignment(int $kelas, int $mapel, int $guru, int $tp, int $slot, int $sequence, string $year, string $semester, string $status): Assignment
    {
        return Assignment::create([
            'id_kelas' => $kelas,
            'id_mapel' => $mapel,
            'id_guru' => $guru,
            'id_tp' => $tp,
            'id_slot' => $slot,
            'academic_year' => $year,
            'semester' => $semester,
            'urutan_tp' => $sequence,
            'judul' => 'Tugas ' . $sequence,
            'tipe' => 'HARIAN',
            'deadline' => now()->addDay(),
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'UPLOAD_FILE',
            'wajib_urut' => true,
            'has_deadline' => true,
            'status' => $status,
        ]);
    }
}
