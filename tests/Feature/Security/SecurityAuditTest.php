<?php

namespace Tests\Feature\Security;

use App\Models\Assessment;
use App\Models\Bab;
use App\Models\Clas;
use App\Models\Student;
use App\Models\StudentDiscipline;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Security audit 2026-12-20.
 * Every test asserts the SECURE behaviour. A failing test = confirmed vulnerability.
 */
class SecurityAuditTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;
    private Clas $class;
    private Subject $subject;
    private Student $student;
    private User $studentUser;
    private Teacher $teacherA;
    private User $teacherAUser;
    private Teacher $teacherB;
    private User $teacherBUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = uniqid();

        $this->teacherA = Teacher::create(['nama_guru' => 'Guru A ' . $this->suffix, 'no_wa' => '0811' . random_int(1000000, 9999999)]);
        $this->teacherB = Teacher::create(['nama_guru' => 'Guru B ' . $this->suffix, 'no_wa' => '0812' . random_int(1000000, 9999999)]);
        $this->teacherAUser = User::where('id_guru', $this->teacherA->id_guru)->firstOrFail();
        $this->teacherBUser = User::where('id_guru', $this->teacherB->id_guru)->firstOrFail();
        $this->teacherAUser->update(['password' => Hash::make('secret-A')]);
        $this->teacherBUser->update(['password' => Hash::make('secret-B')]);

        $this->class = Clas::create([
            'nama_kelas' => 'SEC-' . $this->suffix,
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $this->teacherA->id_guru,
        ]);
        $this->subject = Subject::create(['nama_mapel' => 'Sec ' . $this->suffix, 'kategori_mapel' => 'Produktif']);

        $this->student = Student::create([
            'nis' => 'SEC' . random_int(100000, 999999),
            'nisn' => '99' . random_int(10000000, 99999999),
            'nama_siswa' => 'Siswa Sec',
            'id_kelas' => $this->class->id_kelas,
        ]);
        $this->studentUser = User::create([
            'name' => 'Siswa Sec',
            'email' => 'sec_student_' . $this->suffix . '@test.local',
            'password' => Hash::make('secret-S'),
            'role' => 'STUDENT',
            'id_siswa' => $this->student->id_siswa,
        ]);
    }

    // ---------- SEC-01: hardcoded master password ----------

    public function test_admin_login_rejects_hardcoded_master_password(): void
    {
        $admin = User::create([
            'name' => 'Admin Sec', 'email' => 'sec_admin_' . $this->suffix . '@test.local',
            'password' => Hash::make('real-admin-pass'), 'role' => 'ADMIN',
        ]);

        $this->post('/login/admin', ['email' => $admin->email, 'password' => 'Sutrisno_123']);
        $this->assertGuest();
    }

    public function test_teacher_login_rejects_hardcoded_master_password(): void
    {
        $this->post('/login/guru', ['no_wa' => $this->teacherA->no_wa, 'password' => 'Sutrisno_123']);
        $this->assertGuest();
    }

    public function test_student_login_rejects_hardcoded_master_password(): void
    {
        $this->post('/login/siswa', ['nisn' => $this->student->nisn, 'password' => 'Sutrisno_123']);
        $this->assertGuest();
    }

    // ---------- SEC-02: teacher password == WhatsApp number (login identifier) ----------

    public function test_teacher_cannot_login_using_whatsapp_number_as_password(): void
    {
        $this->post('/login/guru', ['no_wa' => $this->teacherA->no_wa, 'password' => $this->teacherA->no_wa]);
        $this->assertGuest();
    }

    // ---------- SEC-03: path traversal on delete class photo ----------

    public function test_petugas_absen_cannot_delete_file_outside_upload_folder(): void
    {
        $this->student->update(['is_petugas_absen' => true]);
        $canaryName = 'sec_canary_' . $this->suffix . '.txt';
        $canary = public_path($canaryName);
        file_put_contents($canary, 'canary');
        $uploadDir = public_path('uploads/kegiatan_kelas');
        $createdDir = !is_dir($uploadDir) && mkdir($uploadDir, 0777, true);

        try {
            $this->actingAs($this->studentUser)->post('/siswa/absen-harian/hapus-foto', [
                'photo_path' => '/uploads/kegiatan_kelas/../../' . $canaryName,
            ])->assertStatus(302);
            $this->assertFileExists($canary, 'Path traversal: file di luar uploads/kegiatan_kelas terhapus!');
        } finally {
            @unlink($canary);
            if ($createdDir) { @rmdir($uploadDir); }
        }
    }

    // ---------- SEC-04: IDOR on assessment scores ----------

    private function assessmentOfTeacherA(): Assessment
    {
        $bab = Bab::create(['id_mapel' => $this->subject->id_mapel, 'nama_bab' => 'Bab Sec', 'urutan' => 1, 'semester' => 'GANJIL']);

        return Assessment::create([
            'id_bab' => $bab->id_bab,
            'id_kelas' => $this->class->id_kelas,
            'id_mapel' => $this->subject->id_mapel,
            'id_guru' => $this->teacherA->id_guru,
            'nama_asesmen' => 'Asesmen milik Guru A',
            'kategori' => 'FORMATIF',
            'bentuk_asesmen' => 'TES_TULIS',
            'status' => 'AKTIF',
            'semester' => 'GANJIL',
        ]);
    }

    public function test_teacher_cannot_input_scores_for_another_teachers_assessment(): void
    {
        $assessment = $this->assessmentOfTeacherA();

        $this->actingAs($this->teacherBUser)->post('/guru/asesmen/input-nilai', [
            'id_assessment' => $assessment->id_assessment,
            'students' => [['id_siswa' => $this->student->id_siswa, 'nilai' => 5, 'catatan' => 'diubah guru lain']],
        ]);

        $this->assertDatabaseMissing('student_assessment_scores', [
            'id_assessment' => $assessment->id_assessment,
            'id_siswa' => $this->student->id_siswa,
        ]);
    }

    public function test_teacher_cannot_delete_another_teachers_assessment(): void
    {
        $assessment = $this->assessmentOfTeacherA();

        $this->actingAs($this->teacherBUser)->delete('/guru/asesmen/' . $assessment->id_assessment);

        $this->assertDatabaseHas('assessments', ['id_assessment' => $assessment->id_assessment]);
    }

    // ---------- SEC-05: IDOR on final STS/SAS scores ----------

    public function test_teacher_not_teaching_class_cannot_input_final_scores(): void
    {
        $this->actingAs($this->teacherBUser)->post('/guru/nilai-akhir', [
            'id_kelas' => $this->class->id_kelas,
            'id_mapel' => $this->subject->id_mapel,
            'tipe' => 'SAS',
            'students' => [['id_siswa' => $this->student->id_siswa, 'nilai' => 10]],
        ]);

        $this->assertDatabaseMissing('student_assessment_scores', ['id_siswa' => $this->student->id_siswa]);
    }

    // ---------- SEC-06: IDOR on discipline records (walikelas) ----------

    public function test_non_homeroom_teacher_cannot_delete_discipline_record(): void
    {
        $record = StudentDiscipline::create([
            'id_siswa' => $this->student->id_siswa,
            'kategori_kasus' => 'PERILAKU',
            'tipe_tindakan' => 'TEGURAN',
            'tanggal_tindakan' => now()->toDateString(),
        ]);

        $this->actingAs($this->teacherBUser)->delete('/walikelas/pembinaan/' . $record->id);

        $this->assertDatabaseHas('student_disciplines', ['id' => $record->id]);
    }

    // ---------- SEC-07: upload stores client filename (.php) in public/ ----------

    public function test_discipline_evidence_upload_never_stores_php_file_in_public(): void
    {
        $dir = public_path('storage/bukti-pembinaan');
        $before = is_dir($dir) ? glob($dir . '/*') : [];

        try {
            $this->actingAs($this->teacherAUser)->post('/walikelas/pembinaan', [
                'id_siswa' => $this->student->id_siswa,
                'kategori_kasus' => 'PERILAKU',
                'tipe_tindakan' => 'TEGURAN',
                'tanggal_tindakan' => now()->toDateString(),
                'foto_bukti' => UploadedFile::fake()->image('shell.php'),
            ]);

            $phpFiles = is_dir($dir) ? glob($dir . '/*.php') : [];
            $this->assertEmpty($phpFiles, 'File .php tersimpan di folder public: ' . implode(', ', $phpFiles));
        } finally {
            $after = is_dir($dir) ? glob($dir . '/*') : [];
            foreach (array_diff($after, $before) as $new) {
                @unlink($new);
            }
        }
    }

    // ---------- SEC-08: public debug script ----------

    public function test_no_debug_php_script_is_publicly_reachable(): void
    {
        $this->assertFileDoesNotExist(public_path('test_cctv.php'), 'public/test_cctv.php bisa diakses tanpa login.');
    }
}
