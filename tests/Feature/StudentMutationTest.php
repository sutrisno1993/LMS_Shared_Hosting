<?php

namespace Tests\Feature;

use App\Models\Clas;
use App\Models\Student;
use App\Models\StudentDiscipline;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentMutationTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        return User::create([
            'name' => 'Admin Mutasi',
            'email' => 'admin_mut_' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'ADMIN',
        ]);
    }

    public function test_student_entry_exit_with_reason_letter_and_monthly_recap(): void
    {
        $admin = $this->createAdmin();

        $kelas = Clas::create([
            'nama_kelas' => 'X MUTASI ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'source' => 'MANUAL',
        ]);

        $today = now()->toDateString();
        $month = now()->month;
        $year = now()->year;

        // 1. Tambah 2 Siswa Masuk Bulan Ini (1 Siswa Baru, 1 Pindahan Masuk dengan surat)
        $nis1 = 'M' . rand(100000, 999999);
        $nis2 = 'P' . rand(100000, 999999);

        $this->actingAs($admin)->post('/admin/siswa', [
            'nis' => $nis1,
            'nisn' => '0011' . rand(100000, 999999),
            'nama_siswa' => 'Siswa Baru Bulan Ini',
            'id_kelas' => $kelas->id_kelas,
            'jenis_masuk' => 'SISWA_BARU',
            'tanggal_masuk' => $today,
        ])->assertRedirect();

        $suratMasuk = UploadedFile::fake()->create('surat_pindah_masuk.pdf', 64, 'application/pdf');
        $this->actingAs($admin)->post('/admin/siswa', [
            'nis' => $nis2,
            'nisn' => '0022' . rand(100000, 999999),
            'nama_siswa' => 'Siswa Pindahan Masuk',
            'id_kelas' => $kelas->id_kelas,
            'jenis_masuk' => 'PINDAHAN_MASUK',
            'tanggal_masuk' => $today,
            'asal_sekolah' => 'SMKN 1 Contoh',
            'nomor_surat' => '421/01/SMK',
            'file_surat' => $suratMasuk,
        ])->assertRedirect();

        $siswa1 = Student::where('nis', $nis1)->firstOrFail();

        // Tambahkan histori pembinaan SP pada siswa1 untuk memastikan histori tetap aman saat keluar
        $discipline = StudentDiscipline::create([
            'id_siswa' => $siswa1->id_siswa,
            'kategori_kasus' => 'PERILAKU',
            'kasus_detail' => 'Catatan pembinaan sebelum keluar',
            'tipe_tindakan' => 'PEMANGGILAN_ORTU',
            'tanggal_tindakan' => $today,
        ]);

        // 2. Proses Siswa 1 Mengundurkan Diri beserta Alasan & Surat Pengunduran Diri
        $suratKeluar = UploadedFile::fake()->create('surat_pengunduran_diri.pdf', 80, 'application/pdf');
        $this->actingAs($admin)->post("/admin/siswa/{$siswa1->id_siswa}/keluar", [
            'kategori_keluar' => 'MENGUNDURKAN_DIRI',
            'tanggal_keluar' => $today,
            'alasan_keluar' => 'Mengundurkan diri atas permohonan orang tua pindah domisili luar provinsi.',
            'nomor_surat' => '421.5/99/TU/2026',
            'file_surat' => $suratKeluar,
        ])->assertRedirect();

        // 3. Siswa yang keluar TIDAK muncul lagi di daftar siswa aktif kelas (absen guru) & tidak bisa login
        $this->assertEquals(1, Student::where('id_kelas', $kelas->id_kelas)->count());
        \Illuminate\Support\Facades\Auth::logout();
        $this->post('/login/siswa', ['nisn' => $nis1, 'password' => 'Sutrisno_123'])
            ->assertSessionHasErrors('nisn');

        // 4. Namun histori kasus SP tetap terbaca lengkap (relasi tidak null & data tidak terhapus)
        $this->assertEquals('Siswa Baru Bulan Ini', $discipline->fresh()->student->nama_siswa);

        $rawExited = Student::withoutGlobalScope('active')->findOrFail($siswa1->id_siswa);
        $this->assertEquals('MENGUNDURKAN_DIRI', $rawExited->status_siswa);
        $this->assertNotEmpty($rawExited->file_surat_keluar);

        // Bersihkan file dummy surat yang ter-upload saat test
        $siswa2 = Student::where('nis', $nis2)->firstOrFail();
        $mutFiles = \App\Models\StudentMutation::whereIn('id_siswa', [$siswa1->id_siswa, $siswa2->id_siswa])
            ->whereNotNull('file_surat')
            ->pluck('file_surat')
            ->all();
        foreach (array_unique(array_merge([$rawExited->file_surat_keluar], $mutFiles)) as $f) {
            if ($f && file_exists(public_path(ltrim($f, '/')))) {
                @unlink(public_path(ltrim($f, '/')));
            }
        }

        // 5. Verifikasi Rekapitulasi Bulanan (Masuk vs Keluar) di halaman Admin Siswa
        $this->actingAs($admin)->get("/admin/siswa?bulan={$month}&tahun={$year}")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('monthlyRecap.bulan', $month)
                ->where('monthlyRecap.masuk_total', fn ($v) => $v >= 2)
                ->where('monthlyRecap.keluar_total', fn ($v) => $v >= 1)
                ->where('monthlyRecap.keluar_mengundurkan_diri', fn ($v) => $v >= 1)
            );

        // 6. Pulihkan kembali siswa ke AKTIF -> kembali muncul di daftar kelas aktif
        $this->actingAs($admin)->post("/admin/siswa/{$siswa1->id_siswa}/pulihkan")->assertRedirect();
        $this->assertEquals(2, Student::where('id_kelas', $kelas->id_kelas)->count());
    }
}
