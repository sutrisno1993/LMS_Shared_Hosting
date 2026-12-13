<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\LearningObjective;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TpAssessmentSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PerangkatPembelajaranMutationIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    private Teacher $teacher;
    private User $user;
    private Subject $subject;
    private Clas $classA;
    private Clas $classB;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = uniqid();
        $this->teacher = Teacher::create([
            'nama_guru' => 'Guru Mutasi ' . $suffix,
            'kode_guru' => random_int(100000, 999999),
            'hari_tersedia' => ['SENIN'],
        ]);
        $this->user = User::create([
            'name' => $this->teacher->nama_guru,
            'email' => "mutation_{$suffix}@test.local",
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $this->teacher->id_guru,
        ]);
        $this->subject = Subject::create([
            'nama_mapel' => 'Mapel Mutasi ' . $suffix,
            'kategori_mapel' => 'Produktif',
        ]);
        $this->classA = Clas::create(['nama_kelas' => 'MUT-A-' . $suffix, 'shift_operasional' => 'PAGI']);
        $this->classB = Clas::create(['nama_kelas' => 'MUT-B-' . $suffix, 'shift_operasional' => 'PAGI']);

        foreach ([$this->classA, $this->classB] as $class) {
            ClassSubject::create([
                'id_kelas' => $class->id_kelas,
                'id_mapel' => $this->subject->id_mapel,
                'durasi_jp' => 2,
                'id_guru_mutlak' => $this->teacher->id_guru,
                'source' => 'MANUAL',
            ]);
        }
    }

    public function test_cross_tp_update_rejects_a_non_cross_tp_assignment(): void
    {
        [$tp1, $tp2] = $this->validTps();
        $assignment = $this->assignment(['is_cross_tp' => false, 'judul' => 'Bukan lintas TP']);

        $this->actingAs($this->user)
            ->postJson('/guru/perangkat-pembelajaran/cross-tp', $this->crossTpPayload([$tp1->id_tp, $tp2->id_tp], [
                'id_tugas' => $assignment->id_tugas,
                'judul' => 'Tidak boleh berubah',
            ]))
            ->assertNotFound();

        $this->assertDatabaseHas('assignments', [
            'id_tugas' => $assignment->id_tugas,
            'judul' => 'Bukan lintas TP',
            'is_cross_tp' => false,
        ]);
    }

    public function test_cross_tp_update_cannot_change_scope_after_a_submission_exists(): void
    {
        [$tp1, $tp2] = $this->validTps();
        $assignment = $this->assignment(['is_cross_tp' => true]);
        $assignment->mappedTps()->sync([$tp1->id_tp, $tp2->id_tp]);
        AssignmentSubmission::create([
            'id_tugas' => $assignment->id_tugas,
            'id_siswa' => $this->createStudent($this->classA)->id_siswa,
            'file_path' => '',
            'file_name' => 'Nilai guru',
            'file_type' => 'text/plain',
            'file_size' => 0,
            'submitted_at' => now(),
            'first_submitted_at' => now(),
            'status' => 'TERKIRIM',
        ]);
        $otherSubject = Subject::create(['nama_mapel' => 'Mapel Lain ' . uniqid(), 'kategori_mapel' => 'Umum']);

        $response = $this->actingAs($this->user)
            ->postJson('/guru/perangkat-pembelajaran/cross-tp', $this->crossTpPayload([$tp1->id_tp, $tp2->id_tp], [
                'id_tugas' => $assignment->id_tugas,
                'id_kelas' => $this->classB->id_kelas,
                'id_mapel' => $otherSubject->id_mapel,
                'academic_year' => '2027/2028',
                'semester' => 'GENAP',
            ]));

        $response->assertUnprocessable()->assertJsonValidationErrors(['id_kelas', 'id_mapel', 'academic_year', 'semester']);
        $assignment->refresh();
        $this->assertSame($this->classA->id_kelas, $assignment->id_kelas);
        $this->assertSame($this->subject->id_mapel, $assignment->id_mapel);
        $this->assertSame('2026/2027', $assignment->academic_year);
        $this->assertSame('GANJIL', $assignment->semester);
    }

    public function test_cross_tp_rejects_the_entire_tp_set_when_any_tp_is_outside_exact_scope(): void
    {
        [$tp1, $tp2] = $this->validTps();
        $foreignTeacher = Teacher::create(['nama_guru' => 'Guru Asing ' . uniqid(), 'kode_guru' => random_int(100000, 999999)]);
        $foreignTp = $this->tp($foreignTeacher->id_guru, $this->subject->id_mapel, '2026/2027', 'GANJIL', 'TP-ASING');
        $assignment = $this->assignment(['is_cross_tp' => true]);
        $assignment->mappedTps()->sync([$tp1->id_tp, $tp2->id_tp]);

        $this->actingAs($this->user)
            ->postJson('/guru/perangkat-pembelajaran/cross-tp', $this->crossTpPayload([$tp1->id_tp, $tp2->id_tp, $foreignTp->id_tp], [
                'id_tugas' => $assignment->id_tugas,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tp_ids');

        $this->assertSame(
            [$tp1->id_tp, $tp2->id_tp],
            $assignment->mappedTps()->orderBy('learning_objectives.id_tp')->pluck('learning_objectives.id_tp')->all()
        );
    }

    public function test_slot_targets_are_all_authorized_before_any_slot_mutation(): void
    {
        $tp = $this->validTps()[0];
        $slot = $this->slot($tp, 'Judul semula');
        $unauthorizedClass = Clas::create(['nama_kelas' => 'TIDAK-DIAMPU-' . uniqid(), 'shift_operasional' => 'PAGI']);

        $this->actingAs($this->user)
            ->postJson("/guru/perangkat-pembelajaran/tp/{$tp->id_tp}/slots", [
                'slots' => [$this->slotPayload('Judul baru')],
                'target_class_ids' => [$this->classA->id_kelas, $unauthorizedClass->id_kelas],
            ])
            ->assertForbidden();

        $this->assertSame('Judul semula', $slot->fresh()->judul);
        $this->assertDatabaseMissing('assignments', ['id_slot' => $slot->id_slot]);
    }

    public function test_slot_sync_and_all_class_publications_roll_back_together_on_failure(): void
    {
        $tp = $this->validTps()[0];
        $slot = $this->slot($tp, 'Judul semula');
        DB::statement('CREATE TRIGGER fail_second_class_assignment BEFORE INSERT ON assignments WHEN NEW.id_kelas = ' . (int) $this->classB->id_kelas . " BEGIN SELECT RAISE(ABORT, 'simulated publication failure'); END");
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->user)->post("/guru/perangkat-pembelajaran/tp/{$tp->id_tp}/slots", [
                'slots' => [$this->slotPayload('Judul atomik')],
                'target_class_ids' => [$this->classA->id_kelas, $this->classB->id_kelas],
            ]);
            $this->fail('The simulated publication failure should be rethrown.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('simulated publication failure', $exception->getMessage());
            $this->assertSame('Judul semula', $slot->fresh()->judul);
            $this->assertDatabaseMissing('assignments', ['id_slot' => $slot->id_slot]);
        } finally {
            DB::statement('DROP TRIGGER IF EXISTS fail_second_class_assignment');
        }
    }

    private function validTps(): array
    {
        return [
            $this->tp($this->teacher->id_guru, $this->subject->id_mapel, '2026/2027', 'GANJIL', 'TP-1-' . uniqid()),
            $this->tp($this->teacher->id_guru, $this->subject->id_mapel, '2026/2027', 'GANJIL', 'TP-2-' . uniqid()),
        ];
    }

    private function tp(int $teacherId, int $subjectId, string $year, string $semester, string $code): LearningObjective
    {
        $cp = CurriculumCp::create([
            'id_guru' => $teacherId,
            'id_mapel' => $subjectId,
            'academic_year' => $year,
            'semester' => $semester,
            'kode_cp' => 'CP-' . uniqid(),
            'judul_cp' => 'CP Test',
            'deskripsi_cp' => 'CP Test',
        ]);

        return LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_guru' => $teacherId,
            'id_mapel' => $subjectId,
            'academic_year' => $year,
            'semester' => $semester,
            'kode_tp' => $code,
            'deskripsi_tp' => 'TP Test',
        ]);
    }

    private function assignment(array $overrides = []): Assignment
    {
        return Assignment::create(array_merge([
            'id_mapel' => $this->subject->id_mapel,
            'id_kelas' => $this->classA->id_kelas,
            'id_guru' => $this->teacher->id_guru,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'judul' => 'Asesmen lintas TP',
            'tipe' => 'HARIAN',
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'ULANGAN_HARIAN',
            'bentuk_bukti' => 'INPUT_GURU',
            'wajib_urut' => false,
            'has_deadline' => false,
            'max_file_mb' => 20,
            'allowed_ext' => ['pdf'],
            'status' => 'DRAFT',
        ], $overrides));
    }

    private function crossTpPayload(array $tpIds, array $overrides = []): array
    {
        return array_merge([
            'id_mapel' => $this->subject->id_mapel,
            'id_kelas' => $this->classA->id_kelas,
            'academic_year' => '2026/2027',
            'semester' => 'GANJIL',
            'judul' => 'Asesmen lintas TP',
            'bentuk_bukti' => 'INPUT_GURU',
            'status' => 'DRAFT',
            'has_deadline' => false,
            'tp_ids' => $tpIds,
        ], $overrides);
    }

    private function slot(LearningObjective $tp, string $title): TpAssessmentSlot
    {
        return TpAssessmentSlot::create([
            'id_tp' => $tp->id_tp,
            'urutan' => 1,
            'judul' => $title,
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'UPLOAD_FILE',
            'wajib_urut' => true,
        ]);
    }

    private function slotPayload(string $title): array
    {
        return [
            'judul' => $title,
            'fungsi_asesmen' => 'SUMATIF',
            'jenis_kegiatan' => 'TUGAS',
            'bentuk_bukti' => 'UPLOAD_FILE',
            'wajib_urut' => true,
            'class_status' => 'AKTIF',
        ];
    }

    private function createStudent(Clas $class): \App\Models\Student
    {
        return \App\Models\Student::create([
            'nis' => 'MUT' . random_int(100000, 999999),
            'nama_siswa' => 'Siswa Mutasi',
            'id_kelas' => $class->id_kelas,
        ]);
    }
}
