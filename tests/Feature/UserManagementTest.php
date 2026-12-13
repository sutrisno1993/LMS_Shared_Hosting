<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_can_create_user_with_granular_read_write_permissions(): void
    {
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'sa_' . uniqid() . '@test.local',
            'password' => Hash::make('secret'),
            'role' => 'ADMIN',
            'permissions' => null,
        ]);

        // 1. Super Admin membuat staf dengan akses Read-Only di user_management & Write di laporan
        $emailStaf = 'staf_' . uniqid() . '@test.local';
        $this->actingAs($superAdmin)->post('/admin/users', [
            'name' => 'Staf Laporan',
            'email' => $emailStaf,
            'password' => 'rahasia123',
            'permissions' => [
                'master_data' => 'none',
                'kurikulum' => 'read',
                'operasional' => 'read',
                'laporan' => 'write',
                'user_management' => 'read',
            ],
        ])->assertSessionHas('success');

        $staf = User::where('email', $emailStaf)->firstOrFail();
        $this->assertTrue($staf->canAccessModule('laporan', 'write'));
        $this->assertTrue($staf->canAccessModule('kurikulum', 'read'));
        $this->assertFalse($staf->canAccessModule('kurikulum', 'write'));
        $this->assertFalse($staf->canAccessModule('master_data', 'read'));

        // 2. Staf (Read-Only di user_management) bisa membuka /admin/users, tapi ditolak 403 saat mencoba POST /admin/users
        $this->actingAs($staf)->get('/admin/users')->assertStatus(200);
        $this->actingAs($staf)->post('/admin/users', [
            'name' => 'Coba Buat',
            'email' => 'coba_' . uniqid() . '@test.local',
            'password' => 'rahasia123',
        ])->assertStatus(403);
    }
}
