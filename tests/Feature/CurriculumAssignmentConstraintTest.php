<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CurriculumAssignmentConstraintTest extends TestCase
{
    use DatabaseTransactions;

    public function test_assignments_have_unique_slot_class_and_safe_curriculum_foreign_keys(): void
    {
        $indexes = collect(DB::select("PRAGMA index_list('assignments')"));
        $unique = $indexes->first(fn ($index) => (int) $index->unique === 1 && $index->name === 'uq_assignments_slot_class');

        $this->assertNotNull($unique);
        $this->assertSame(
            ['id_slot', 'id_kelas'],
            collect(DB::select("PRAGMA index_info('uq_assignments_slot_class')"))->pluck('name')->all()
        );

        $foreignKeys = collect(DB::select("PRAGMA foreign_key_list('assignments')"));
        $this->assertTrue($foreignKeys->contains(fn ($fk) => $fk->from === 'id_slot' && $fk->table === 'tp_assessment_slots' && $fk->on_delete === 'SET NULL'));
        $this->assertTrue($foreignKeys->contains(fn ($fk) => $fk->from === 'id_tp' && $fk->table === 'learning_objectives' && $fk->on_delete === 'SET NULL'));
    }

    public function test_blanket_admin_curriculum_permission_is_reversed_with_a_rollback_backup(): void
    {
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('admin_curriculum_permission_migration_backups'));

        $adminId = DB::table('users')->insertGetId([
            'name' => 'Admin Tanpa Izin Otomatis',
            'email' => 'admin-no-auto-' . uniqid() . '@test.local',
            'password' => 'not-used',
            'role' => 'ADMIN',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(0, (int) DB::table('users')->where('id', $adminId)->value('can_monitor_curriculum'));
    }
}
