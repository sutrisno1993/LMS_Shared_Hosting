<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\CurriculumCp;
use App\Models\Event;
use App\Models\LearningObjective;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\EffectiveWeekService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EffectiveWeeksAndHandoverTest extends TestCase
{
    use DatabaseTransactions;

    public function test_effective_weeks_excludes_events_and_respects_kelas_xii_end_date(): void
    {
        AppSetting::current()->update(['kelas_xii_end_date' => '2026-03-13']);

        // 2 Maret - 27 Maret 2026 = 4 minggu penuh (20 hari kerja)
        // Untuk Kelas XII Semester GENAP dengan kelas_xii_end_date = 2026-03-13 -> hanya 2 minggu (10 hari kerja)
        $service = app(EffectiveWeekService::class);

        $weeksRegular = $service->calculateEffectiveWeeks('2026-03-02', '2026-03-27', 'X', 'GENAP');
        $weeksXii = $service->calculateEffectiveWeeks('2026-03-02', '2026-03-27', 'XII', 'GENAP');

        $this->assertEquals(4, $weeksRegular);
        $this->assertEquals(2, $weeksXii);

        // Tambah 5 hari libur penuh pada minggu pertama
        foreach (['2026-03-02', '2026-03-03', '2026-03-04', '2026-03-05', '2026-03-06'] as $d) {
            Event::create(['nama_event' => 'Libur', 'tanggal' => $d, 'target_shift' => null, 'jam_ke' => null, 'target_kelas' => null]);
        }
        $weeksAfterHoliday = $service->calculateEffectiveWeeks('2026-03-02', '2026-03-27', 'X', 'GENAP');
        $this->assertEquals(3, $weeksAfterHoliday);
    }

    public function test_teacher_handover_records_history_and_transfers_cp_tp(): void
    {
        $admin = User::create([
            'name' => 'Admin Handover',
            'email' => 'adm_ho_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $pakTaman = Teacher::create(['nama_guru' => 'Pak Taman', 'is_active' => true]);
        $pakSamsul = Teacher::create(['nama_guru' => 'Pak Samsul', 'is_active' => true]);

        $kelas = Clas::create(['nama_kelas' => 'X TKJ 3 ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $mapel = Subject::create(['nama_mapel' => 'Matematika ' . uniqid(), 'kategori_mapel' => 'Umum', 'is_active' => true]);

        $cs = ClassSubject::create([
            'id_kelas' => $kelas->id_kelas,
            'id_mapel' => $mapel->id_mapel,
            'durasi_jp' => 4,
            'id_guru_mutlak' => $pakTaman->id_guru,
        ]);

        $cp = CurriculumCp::create([
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $pakTaman->id_guru,
            'kode_cp' => 'CP-1',
            'judul_cp' => 'Aljabar',
            'deskripsi_cp' => 'Aljabar dasar',
            'urutan' => 1,
        ]);

        $tp = LearningObjective::create([
            'id_cp' => $cp->id_cp,
            'id_mapel' => $mapel->id_mapel,
            'id_guru' => $pakTaman->id_guru,
            'kode_tp' => 'TP-1',
            'deskripsi_tp' => 'Persamaan Linear',
            'urutan' => 1,
        ]);

        $this->actingAs($admin)->post('/admin/kurikulum-kelas/handover', [
            'id_class_subject' => $cs->id_class_subject,
            'id_guru_baru' => $pakSamsul->id_guru,
            'tanggal_efektif' => '2026-09-01',
            'alasan' => 'Mutasi tugas guru',
            'handover_cp_tp' => true,
        ])->assertSessionHas('success');

        $this->assertEquals($pakSamsul->id_guru, $cs->fresh()->id_guru_mutlak);
        $this->assertEquals($pakSamsul->id_guru, $cp->fresh()->id_guru);
        $this->assertEquals($pakSamsul->id_guru, $tp->fresh()->id_guru);

        $this->assertDatabaseHas('class_subject_teacher_histories', [
            'id_class_subject' => $cs->id_class_subject,
            'id_guru_lama' => $pakTaman->id_guru,
            'id_guru_baru' => $pakSamsul->id_guru,
            'handover_cp_tp' => 1,
        ]);
    }
}
