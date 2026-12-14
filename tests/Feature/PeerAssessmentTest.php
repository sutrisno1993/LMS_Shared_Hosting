<?php

namespace Tests\Feature;

use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PeerAssessmentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_structural_and_honorer_peer_groups_and_max_three_peers_limit(): void
    {
        $admin = User::create([
            'name' => 'Admin Peer',
            'email' => 'adm_peer_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        // 5 Guru Struktural (1 penilai + 4 target, untuk menguji batas maksimal 3)
        $sPenilai = Teacher::create(['nama_guru' => 'Struktural Penilai', 'is_struktural' => true, 'jabatan_struktural' => 'Waka Kurikulum', 'is_active' => true]);
        $uPenilai = User::create(['name' => $sPenilai->nama_guru, 'email' => 'sp_peer_' . uniqid() . '@test.local', 'password' => Hash::make('secret'), 'role' => 'TEACHER', 'id_guru' => $sPenilai->id_guru]);

        $sTarget1 = Teacher::create(['nama_guru' => 'Struktural 1', 'is_struktural' => true, 'is_active' => true]);
        $sTarget2 = Teacher::create(['nama_guru' => 'Struktural 2', 'is_struktural' => true, 'is_active' => true]);
        $sTarget3 = Teacher::create(['nama_guru' => 'Struktural 3', 'is_struktural' => true, 'is_active' => true]);
        $sTarget4 = Teacher::create(['nama_guru' => 'Struktural 4', 'is_struktural' => true, 'is_active' => true]);

        // 1 Guru Honorer
        $honorer = Teacher::create(['nama_guru' => 'Guru Honorer A', 'is_honorer' => true, 'is_active' => true]);

        $q = Questionnaire::create([
            'judul' => 'Penilaian Rekan Sejawat 2026',
            'tipe' => 'REKAN_SEJAWAT',
            'is_active' => true,
            'public_token' => 'tokpeer_' . uniqid(),
        ]);
        $qq = QuestionnaireQuestion::create([
            'id_questionnaire' => $q->id_questionnaire,
            'pertanyaan' => 'Bagaimana kerjasama tim rekan Anda?',
        ]);

        // 1. Struktural hanya melihat 3 rekan Struktural yang di-generate sistem (bukan Honorer)
        $resIndex = $this->actingAs($uPenilai)->get('/guru/penilaian-sejawat')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('groupLabel', 'STRUKTURAL')
                ->where('maxPeers', 3)
                ->has('peers', 3)
            );

        $assignedPeers = $resIndex->viewData('page')['props']['peers'];
        $assignedIds = array_column($assignedPeers, 'id_guru');
        $this->assertNotContains($honorer->id_guru, $assignedIds);

        // 2. Struktural mencoba menilai Guru Honorer -> 403 Forbidden
        $this->actingAs($uPenilai)->post('/guru/penilaian-sejawat', [
            'id_questionnaire' => $q->id_questionnaire,
            'id_guru_target' => $honorer->id_guru,
            'responses' => [$qq->id_q_question => 5],
        ])->assertStatus(403);

        // 3. Menilai 3 rekan Struktural yang dipasangkan sistem -> Berhasil
        foreach ($assignedIds as $targetId) {
            $this->actingAs($uPenilai)->post('/guru/penilaian-sejawat', [
                'id_questionnaire' => $q->id_questionnaire,
                'id_guru_target' => $targetId,
                'responses' => [$qq->id_q_question => 5],
                'komentar' => 'Sangat kolaboratif',
            ])->assertSessionHas('success');
        }

        // 4. Mencoba menilai rekan ke-4 yang tidak dipasangkan sistem -> 403 Forbidden
        $unassignedId = collect([$sTarget1->id_guru, $sTarget2->id_guru, $sTarget3->id_guru, $sTarget4->id_guru])
            ->first(fn ($id) => !in_array($id, $assignedIds, true));

        $this->actingAs($uPenilai)->post('/guru/penilaian-sejawat', [
            'id_questionnaire' => $q->id_questionnaire,
            'id_guru_target' => $unassignedId,
            'responses' => [$qq->id_q_question => 4],
        ])->assertStatus(403);

        // 5. Laporan Admin menampilkan hasil penilaian rekan sejawat
        $this->actingAs($admin)->get("/admin/kuesioner/{$q->id_questionnaire}/report")
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('questionnaire.tipe', 'REKAN_SEJAWAT')
                ->has('rekapGuru', 3)
            );
    }
}
