<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Assessment;
use App\Models\Bab;
use App\Models\Clas;
use App\Models\ClassDailyLink;
use App\Models\ClassSubject;
use App\Models\KbmSession;
use App\Models\Student;
use App\Models\StudentAssessmentScore;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParentClassMonitorTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dynamic_parent_link_displays_morning_photo_lateness_live_kbm_and_running_leaderboard(): void
    {
        AppSetting::current()->update(['operation_mode' => 'SIMPLE']);
        $today = now()->toDateString();
        $days = ['MINGGU', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];
        $hariIni = $days[now()->dayOfWeek];

        $guru = Teacher::create([
            'nama_guru' => 'Pak Endang Guru & Walas',
            'shift_pagi' => true,
            'piket_pagi' => [$hariIni],
            'is_active' => true,
        ]);
        $uGuru = User::create([
            'name' => $guru->nama_guru,
            'email' => 'gw_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $guru->id_guru,
        ]);

        $kelas = Clas::create([
            'nama_kelas' => 'X PANTAU ' . uniqid(),
            'shift_operasional' => 'PAGI',
            'id_guru_wali' => $guru->id_guru,
            'is_active' => true,
        ]);

        $mapel = Subject::create([
            'nama_mapel' => 'Kelistrikan Motor ' . uniqid(),
            'kategori_mapel' => 'Produktif',
            'kkm' => 75,
            'is_active' => true,
        ]);

        $cs = ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $guru->id_guru,
        ]);

        $sJuara1 = Student::create([
            'nis' => 'J1' . rand(1000, 9999),
            'nama_siswa' => 'Andi Peringkat Satu',
            'id_kelas' => $kelas->id_kelas,
            'is_petugas_absen' => true,
        ]);
        $sTelat = Student::create([
            'nis' => 'J2' . rand(1000, 9999),
            'nama_siswa' => 'Bima Terlambat Hujan',
            'id_kelas' => $kelas->id_kelas,
        ]);

        $uPetugas = User::create([
            'name' => $sJuara1->nama_siswa,
            'email' => 'ptg_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'STUDENT',
            'id_siswa' => $sJuara1->id_siswa,
        ]);

        // 1. Petugas Absen mengunggah foto kegiatan pagi (1x1 base64 JPEG/PNG) + simpan absen harian
        $tinyPngBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

        $this->actingAs($uPetugas)->post('/siswa/absen-harian/foto-pagi', [
            'foto_base64' => $tinyPngBase64,
            'catatan_pagi' => 'Doa pagi bersama di kelas sebelum praktik',
        ])->assertRedirect();

        $this->actingAs($uPetugas)->post('/siswa/absen-harian', [
            'records' => [
                ['id_siswa' => $sJuara1->id_siswa, 'status' => 'HADIR', 'keterangan' => ''],
                ['id_siswa' => $sTelat->id_siswa, 'status' => 'ALPA', 'keterangan' => ''],
            ],
        ])->assertRedirect();

        $link = ClassDailyLink::where('id_kelas', $kelas->id_kelas)->where('tanggal', $today)->firstOrFail();
        $oldToken = $link->share_token;
        $this->assertNotEmpty($link->foto_kegiatan_pagi);

        // 2. Petugas Piket mencatat Bima Terlambat dengan alasan jelas
        $this->actingAs($uGuru)->post('/guru/tugas-piket/siswa-telat', [
            'id_siswa' => $sTelat->id_siswa,
            'alasan' => 'Macet hujan deras di jalan raya',
            'tindakan' => 'Pembinaan disiplin',
        ])->assertRedirect();

        // 3. Guru masuk kelas, mengunggah foto KBM, & mengisi materi yang sedang dipelajari
        $this->actingAs($uGuru)->post('/guru/sesi-kbm/buka-kelas', [
            'id_class_subject' => $cs->id_class_subject,
        ])->assertRedirect();

        $sesi = KbmSession::where('id_kelas', $kelas->id_kelas)->where('tanggal', $today)->firstOrFail();

        $this->actingAs($uGuru)->post("/guru/sesi-kbm/{$sesi->id}/selfie", [
            'foto' => $tinyPngBase64,
        ])->assertRedirect();

        $this->actingAs($uGuru)->post("/guru/sesi-kbm/{$sesi->id}/presensi", [
            'materi_log' => 'Praktik Sistem Pengapian Sepeda Motor Injeksi',
            'students' => [
                ['id' => $sJuara1->id_siswa, 'status' => 'HADIR'],
                ['id' => $sTelat->id_siswa, 'status' => 'HADIR'],
            ],
        ])->assertRedirect();

        // 4. Guru menginput nilai asesmen untuk menguji Peringkat Berjalan & Pick Detail 1 Anak
        $bab = Bab::create([
            'id_mapel' => $mapel->id_mapel,
            'nama_bab' => 'Bab Pengapian',
            'urutan' => 1,
            'semester' => 'GANJIL',
        ]);
        $asesmen = Assessment::create([
            'id_bab' => $bab->id_bab,
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $guru->id_guru,
            'nama_asesmen' => 'Ulangan Praktik 1',
            'kategori' => 'FORMATIF',
            'bentuk_asesmen' => 'Praktik',
            'tanggal' => $today,
            'status' => 'SELESAI',
            'semester' => 'GANJIL',
        ]);
        StudentAssessmentScore::create(['id_assessment' => $asesmen->id_assessment, 'id_siswa' => $sJuara1->id_siswa, 'nilai' => 95]);
        StudentAssessmentScore::create(['id_assessment' => $asesmen->id_assessment, 'id_siswa' => $sTelat->id_siswa, 'nilai' => 82]);

        // 5. Wali Murid membuka link TANPA LOGIN (Guest Read-Only)
        Auth::logout();

        $this->get("/pantau-kelas/{$oldToken}")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Public/PantauKelas')
                ->where('morningActivity.caption', 'Doa pagi bersama di kelas sebelum praktik')
                ->has('morningActivity.photos', 1)
                ->where('attendanceSummary.hadir', 2)
                ->where('attendanceSummary.terlambat', 1)
                ->has('kbmTimeline', 1)
                ->where('kbmTimeline.0.materi_log', 'Praktik Sistem Pengapian Sepeda Motor Injeksi')
                ->where('leaderboard.0.id_siswa', $sJuara1->id_siswa)
                ->where('leaderboard.0.peringkat', 1)
                ->where('leaderboard.1.id_siswa', $sTelat->id_siswa)
                ->where('leaderboard.1.peringkat', 2)
            );

        // 6. Wali Kelas mereset token -> link lama 404, link baru 200
        $this->actingAs($uGuru)->post('/walikelas/absen-harian/reset-link', [
            'tanggal' => $today,
        ])->assertRedirect();

        $newToken = $link->fresh()->share_token;
        $this->assertNotEquals($oldToken, $newToken);

        Auth::logout();
        $this->get("/pantau-kelas/{$oldToken}")->assertStatus(404);
        $this->get("/pantau-kelas/{$newToken}")->assertStatus(200);

        // Bersihkan file dummy foto test dari public/uploads
        foreach (array_merge($link->foto_kegiatan_pagi ?? [], [$sesi->fresh()->foto_selfie]) as $f) {
            if ($f && file_exists(public_path(ltrim($f, '/')))) {
                @unlink(public_path(ltrim($f, '/')));
            }
        }
    }
}
