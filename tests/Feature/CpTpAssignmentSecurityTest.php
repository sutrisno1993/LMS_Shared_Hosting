<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Clas;
use App\Models\LearningObjective;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CpTpAssignmentSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private User $studentUser;
    private User $teacherUser;
    private Student $student;
    private Teacher $teacher;
    private Clas $class;
    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = uniqid();
        $this->teacher = Teacher::create([
            'nama_guru' => 'Guru Security ' . $suffix,
            'kode_guru' => random_int(100000, 999999),
            'hari_tersedia' => ['SENIN'],
        ]);
        $this->class = Clas::create([
            'nama_kelas' => 'SEC-' . $suffix,
            'shift_operasional' => 'PAGI',
        ]);
        $this->subject = Subject::create([
            'nama_mapel' => 'Security ' . $suffix,
            'kategori_mapel' => 'Produktif',
        ]);
        $this->student = Student::create([
            'nis' => 'SEC' . random_int(100000, 999999),
            'nama_siswa' => 'Siswa Security',
            'id_kelas' => $this->class->id_kelas,
        ]);
        $this->studentUser = User::create([
            'name' => $this->student->nama_siswa,
            'email' => 'student_' . $suffix . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'STUDENT',
            'id_siswa' => $this->student->id_siswa,
        ]);
        $this->teacherUser = User::create([
            'name' => $this->teacher->nama_guru,
            'email' => 'teacher_' . $suffix . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $this->teacher->id_guru,
        ]);
    }

    public function test_locked_assignment_detail_is_always_forbidden_for_browser_json_and_inertia(): void
    {
        $tp = LearningObjective::create([
            'id_guru' => $this->teacher->id_guru,
            'id_mapel' => $this->subject->id_mapel,
            'kode_tp' => 'TP-SEC',
            'deskripsi_tp' => 'TP security',
            'semester' => 'GANJIL',
        ]);
        $this->assignment(['id_tp' => $tp->id_tp, 'urutan_tp' => 1]);
        $locked = $this->assignment(['id_tp' => $tp->id_tp, 'urutan_tp' => 2]);

        $url = "/siswa/tugas/{$locked->id_tugas}";

        $this->actingAs($this->studentUser)->get($url)->assertForbidden();
        $this->actingAs($this->studentUser)->getJson($url)->assertForbidden();
        $version = app(\App\Http\Middleware\HandleInertiaRequests::class)
            ->version(\Illuminate\Http\Request::create($url));
        $this->actingAs($this->studentUser)->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'Accept' => 'text/html, application/xhtml+xml',
        ])->assertForbidden();
    }

    public function test_configured_extension_cannot_enable_executable_upload_and_mime_must_match(): void
    {
        Storage::fake('public');
        $assignment = $this->assignment([
            'allowed_ext' => ['pdf', 'php', '../php', '.pdf'],
            'bentuk_bukti' => 'UPLOAD_FILE',
        ]);

        $this->actingAs($this->studentUser)
            ->postJson("/siswa/tugas/{$assignment->id_tugas}/submit", [
                'file' => UploadedFile::fake()->create('shell.php', 2, 'application/x-httpd-php'),
            ])
            ->assertUnprocessable();

        $this->actingAs($this->studentUser)
            ->postJson("/siswa/tugas/{$assignment->id_tugas}/submit", [
                'file' => UploadedFile::fake()->create('fake.pdf', 2, 'text/x-php'),
            ])
            ->assertUnprocessable();

        $this->assertDatabaseMissing('assignment_submissions', [
            'id_tugas' => $assignment->id_tugas,
            'id_siswa' => $this->student->id_siswa,
        ]);
        Storage::disk('public')->assertDirectoryEmpty('tugas/' . $assignment->id_tugas);
    }

    public function test_stored_file_is_removed_when_database_throws_query_exception(): void
    {
        Storage::fake('public');
        $assignment = $this->assignment(['bentuk_bukti' => 'UPLOAD_FILE']);

        DB::statement("CREATE TRIGGER fail_submission_insert BEFORE INSERT ON assignment_submissions BEGIN SELECT RAISE(ABORT, 'simulated race'); END");
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->studentUser)
                ->postJson("/siswa/tugas/{$assignment->id_tugas}/submit", [
                    'file' => UploadedFile::fake()->image('answer.png'),
                ]);
            $this->fail('The simulated database race should be rethrown.');
        } catch (QueryException) {
            Storage::disk('public')->assertDirectoryEmpty('tugas/' . $assignment->id_tugas);
        } finally {
            DB::statement('DROP TRIGGER IF EXISTS fail_submission_insert');
        }
    }

    public function test_teacher_cannot_create_missing_student_submission_for_student_upload_types(): void
    {
        foreach (['UPLOAD_FILE', 'TEKS_TAUTAN'] as $type) {
            $assignment = $this->assignment(['bentuk_bukti' => $type]);

            $this->actingAs($this->teacherUser)
                ->postJson("/guru/perangkat-pembelajaran/tugas/{$assignment->id_tugas}/grade", [
                    'id_siswa' => $this->student->id_siswa,
                    'action' => 'GRADE',
                    'nilai' => 80,
                ])
                ->assertUnprocessable();

            $this->assertDatabaseMissing('assignment_submissions', [
                'id_tugas' => $assignment->id_tugas,
                'id_siswa' => $this->student->id_siswa,
            ]);
        }
    }

    public function test_grade_action_requires_nilai(): void
    {
        $assignment = $this->assignment(['bentuk_bukti' => 'INPUT_GURU']);

        $this->actingAs($this->teacherUser)
            ->postJson("/guru/perangkat-pembelajaran/tugas/{$assignment->id_tugas}/grade", [
                'id_siswa' => $this->student->id_siswa,
                'action' => 'GRADE',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nilai');

        $this->assertDatabaseMissing('assignment_submissions', ['id_tugas' => $assignment->id_tugas]);
    }

    public function test_remedial_action_requires_nilai_remedial(): void
    {
        $assignment = $this->assignment(['bentuk_bukti' => 'INPUT_GURU']);
        $this->submission($assignment, ['nilai' => 60, 'status' => 'DINILAI']);

        $this->actingAs($this->teacherUser)
            ->postJson("/guru/perangkat-pembelajaran/tugas/{$assignment->id_tugas}/grade", [
                'id_siswa' => $this->student->id_siswa,
                'action' => 'REMEDIAL',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nilai_remedial');

        $this->assertDatabaseMissing('assignment_submission_histories', [
            'id_tugas' => $assignment->id_tugas,
            'event_type' => 'REMEDIAL_GRADE',
        ]);
    }

    private function assignment(array $overrides = []): Assignment
    {
        return Assignment::create(array_merge([
            'id_mapel' => $this->subject->id_mapel,
            'id_kelas' => $this->class->id_kelas,
            'id_guru' => $this->teacher->id_guru,
            'judul' => 'Tugas Security',
            'deskripsi' => 'Test',
            'tipe' => 'HARIAN',
            'deadline' => now()->addDay(),
            'max_file_mb' => 20,
            'allowed_ext' => ['pdf', 'docx', 'jpg', 'png'],
            'status' => 'AKTIF',
            'bentuk_bukti' => 'UPLOAD_FILE',
            'wajib_urut' => true,
            'has_deadline' => true,
            'is_cross_tp' => false,
        ], $overrides));
    }

    private function submission(Assignment $assignment, array $overrides = []): AssignmentSubmission
    {
        return AssignmentSubmission::create(array_merge([
            'id_tugas' => $assignment->id_tugas,
            'id_siswa' => $this->student->id_siswa,
            'file_path' => '',
            'file_name' => 'Penilaian Langsung Guru',
            'file_type' => 'text/plain',
            'file_size' => 0,
            'submitted_at' => now(),
            'first_submitted_at' => now(),
            'status' => 'TERKIRIM',
            'attempt_number' => 1,
        ], $overrides));
    }
}
