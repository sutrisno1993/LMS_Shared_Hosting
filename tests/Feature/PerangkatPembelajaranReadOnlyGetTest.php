<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use App\Services\CpTpLearningService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class PerangkatPembelajaranReadOnlyGetTest extends TestCase
{
    use DatabaseTransactions;

    public function test_index_does_not_run_legacy_curriculum_migration(): void
    {
        $teacher = Teacher::create([
            'nama_guru' => 'Guru Read Only',
            'kode_guru' => random_int(100000, 999999),
            'hari_tersedia' => [],
        ]);

        $user = User::create([
            'name' => 'Guru Read Only',
            'email' => 'guru-read-only-' . uniqid() . '@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'TEACHER',
            'id_guru' => $teacher->id_guru,
        ]);

        $service = Mockery::mock(CpTpLearningService::class);
        $service->shouldNotReceive('migrateLegacyCurriculumSafely');
        $this->app->instance(CpTpLearningService::class, $service);

        $this->actingAs($user)
            ->get('/guru/perangkat-pembelajaran')
            ->assertOk();
    }
}
