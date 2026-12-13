<?php

namespace Tests\Feature;

use App\Models\Clas;
use App\Models\ClassSubject;
use App\Models\JpSchedule;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Timetable;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ScheduleConflictAndEmptySlotsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_timetable_detects_teacher_conflicts_and_empty_slots(): void
    {
        $admin = User::create([
            'name' => 'Admin Jadwal',
            'email' => 'adm_j_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        $guru = Teacher::create(['nama_guru' => 'Guru Bentrok', 'shift_pagi' => true, 'is_active' => true]);
        $mapel = Subject::create(['nama_mapel' => 'Matematika ' . uniqid(), 'kategori_mapel' => 'Umum', 'is_active' => true]);

        $k1 = Clas::create(['nama_kelas' => 'X JADWAL 1 ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);
        $k2 = Clas::create(['nama_kelas' => 'X JADWAL 2 ' . uniqid(), 'shift_operasional' => 'PAGI', 'is_active' => true]);

        $cs1 = ClassSubject::create(['id_kelas' => $k1->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guru->id_guru]);
        $cs2 = ClassSubject::create(['id_kelas' => $k2->id_kelas, 'id_mapel' => $mapel->id_mapel, 'durasi_jp' => 2, 'id_guru_mutlak' => $guru->id_guru]);

        // Buat 2 slot JP KBM untuk PAGI (SENIN jam 1 & jam 2)
        JpSchedule::create(['shift' => 'PAGI', 'hari' => 'SENIN', 'jam_ke' => 1, 'waktu_mulai' => '07:00', 'waktu_selesai' => '07:45', 'is_kbm' => true]);
        JpSchedule::create(['shift' => 'PAGI', 'hari' => 'SENIN', 'jam_ke' => 2, 'waktu_mulai' => '07:45', 'waktu_selesai' => '08:30', 'is_kbm' => true]);

        // Guru yang sama dijadwalkan di k1 dan k2 pada SENIN jam_ke 1 -> BENTROK! (jam_ke 2 kosong)
        Timetable::create(['id_class_subject' => $cs1->id_class_subject, 'id_guru' => $guru->id_guru, 'hari' => 'SENIN', 'jam_ke' => 1]);
        Timetable::create(['id_class_subject' => $cs2->id_class_subject, 'id_guru' => $guru->id_guru, 'hari' => 'SENIN', 'jam_ke' => 1]);

        $this->actingAs($admin)->get("/admin/timetable?id_kelas={$k1->id_kelas}")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->has('scheduleConflicts', 1)
                ->where('scheduleConflicts.0.id_guru', $guru->id_guru)
                ->where('scheduleConflicts.0.jam_ke', 1)
                ->has('emptySlotsSummary')
            );
    }
}
