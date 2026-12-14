<?php

namespace Tests\Feature;

use App\Models\Questionnaire;
use App\Models\QuestionnaireQuestion;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StructuralLevelAndMasterGuideTest extends TestCase
{
    use DatabaseTransactions;

    public function test_import_guru_supports_honorer_and_struktural_level_and_level_1_is_excluded_from_peer_questionnaire(): void
    {
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'adm_sl_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
        ]);

        // 1. Import guru via importGuru (Level 1 Pimpinan, Level 2 Waka, & Honorer)
        $this->actingAs($admin)->post('/admin/guru/import', [
            'teachers' => [
                [
                    'nama_guru' => 'Kepala Sekolah Lv1',
                    'kode_guru' => 901,
                    'is_honorer' => false,
                    'is_struktural' => true,
                    'struktural_level' => 1,
                    'jabatan_struktural' => 'Kepala Sekolah',
                ],
                [
                    'nama_guru' => 'Waka Kurikulum Lv2',
                    'kode_guru' => 902,
                    'is_honorer' => false,
                    'is_struktural' => true,
                    'struktural_level' => 2,
                    'jabatan_struktural' => 'Waka Kurikulum',
                ],
                [
                    'nama_guru' => 'Waka Kesiswaan Lv2',
                    'kode_guru' => 903,
                    'is_honorer' => false,
                    'is_struktural' => true,
                    'struktural_level' => 2,
                    'jabatan_struktural' => 'Waka Kesiswaan',
                ],
                [
                    'nama_guru' => 'Guru Honorer Import',
                    'kode_guru' => 904,
                    'is_honorer' => true,
                    'is_struktural' => false,
                ],
            ],
        ])->assertRedirect();

        $lv1 = Teacher::where('kode_guru', 901)->firstOrFail();
        $lv2A = Teacher::where('kode_guru', 902)->firstOrFail();
        $lv2B = Teacher::where('kode_guru', 903)->firstOrFail();
        $honorer = Teacher::where('kode_guru', 904)->firstOrFail();

        $this->assertEquals(1, $lv1->struktural_level);
        $this->assertEquals(2, $lv2A->struktural_level);
        $this->assertTrue($honorer->is_honorer);

        $uLv2A = User::create([
            'name' => $lv2A->nama_guru,
            'email' => 'lv2a_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'TEACHER',
            'id_guru' => $lv2A->id_guru,
        ]);

        $q = Questionnaire::create([
            'judul' => 'Peer Assessment Lv2 Only',
            'tipe' => 'REKAN_SEJAWAT',
            'is_active' => true,
            'public_token' => 'tok_sl_' . uniqid(),
        ]);
        $qq = QuestionnaireQuestion::create([
            'id_questionnaire' => $q->id_questionnaire,
            'pertanyaan' => 'Penilaian kinerja?',
        ]);

        // 2. Waka Lv2 TIDAK bisa menilai Kepala Sekolah Lv1 (403), tapi bisa menilai Waka Lv2 lain
        $this->actingAs($uLv2A)->post('/guru/penilaian-sejawat', [
            'id_questionnaire' => $q->id_questionnaire,
            'id_guru_target' => $lv1->id_guru,
            'responses' => [$qq->id_q_question => 5],
        ])->assertStatus(403);

        $this->actingAs($uLv2A)->post('/guru/penilaian-sejawat', [
            'id_questionnaire' => $q->id_questionnaire,
            'id_guru_target' => $lv2B->id_guru,
            'responses' => [$qq->id_q_question => 5],
        ])->assertSessionHas('success');

        // 3. Dashboard Admin mengirim masterSetupChecklist (6 langkah)
        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->has('masterSetupChecklist', 6)
            );
    }
}
