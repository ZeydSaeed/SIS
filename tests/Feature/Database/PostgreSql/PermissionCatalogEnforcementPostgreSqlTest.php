<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Security\Authorization\PermissionCatalog;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/** «المستخدمون والصلاحيات» (2026-12-09): each action's fine permission, the derived grants and the job roles. */
final class PermissionCatalogEnforcementPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    #[Test]
    public function the_catalog_is_seeded_with_arabic_names_and_the_job_roles(): void
    {
        app(SecurityPermissionSeeder::class)->run();

        $permissions = DB::table(SchemaHelper::qualified('security', 'permissions'))->pluck('name', 'code');
        foreach (PermissionCatalog::definitions() as $def) {
            $this->assertSame($def['name'], $permissions[$def['code']] ?? null, $def['code']);
        }
        $this->assertSame(count(PermissionCatalog::codes()), $this->roleCodes('system_admin')->count());
        $this->assertTrue($this->roleCodes('teacher')->contains('grades.create'));
        $this->assertFalse($this->roleCodes('teacher')->contains('grades.finalize'));
        $this->assertSame('مدرس', DB::table(SchemaHelper::qualified('security', 'roles'))->where('code', 'teacher')->value('name'));
    }

    #[Test]
    public function a_module_role_keeps_its_actions_and_loses_one_taken_away_even_after_seeding_again(): void
    {
        $schoolId = $this->createSchool('SCH-PC-1', 'Catalog School');
        $yearId = $this->createAcademicYear('AY-PC-1');
        $seeder = app(SecurityPermissionSeeder::class);
        $seeder->run();
        $this->assertTrue($this->roleCodes('teachers_manager')->contains('teachers.code'));

        // An administrator takes «إصدار رقم تعريفي جديد» away from the role; seeding again does not give it back.
        $roleId = (int) DB::table(SchemaHelper::qualified('security', 'roles'))->where('code', 'teachers_manager')->value('id');
        $permissionId = (int) DB::table(SchemaHelper::qualified('security', 'permissions'))->where('code', 'teachers.code')->value('id');
        DB::table(SchemaHelper::qualified('security', 'role_permissions'))->where(['role_id' => $roleId, 'permission_id' => $permissionId])->delete();
        $seeder->run();
        $this->assertFalse($this->roleCodes('teachers_manager')->contains('teachers.code'));

        $this->actingAsTeachersManagerForSchool($schoolId);
        $teacherId = (int) $this->postJson('/api/v1/teachers', [
            'academic_year_id' => $yearId,
            'employee_code' => 'T-PC-1',
            'first_name' => 'Fine',
            'last_name' => 'Permission',
        ], ['X-Idempotency-Key' => 'pc-reg'])->assertCreated()->json('data.teacher_id');

        $this->postJson('/api/v1/teachers/'.$teacherId.'/change-employee-code', ['employee_code' => 'T-PC-2'], ['X-Idempotency-Key' => 'pc-chg'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'security.permission_denied')
            ->assertJsonPath('permission', 'teachers.code');
        $this->assertDatabaseHas(SchemaHelper::qualified('teachers', 'teachers'), ['id' => $teacherId, 'employee_code' => 'T-PC-1']);
    }

    #[Test]
    public function a_permission_not_seeded_yet_does_not_block_the_route(): void
    {
        $schoolId = $this->createSchool('SCH-PC-3', 'Catalog School 3');
        $yearId = $this->createAcademicYear('AY-PC-3');
        $this->actingAsTeachersManagerForSchool($schoolId);
        // The database is older than the catalog: «teachers.code» is not there at all.
        $permissionId = (int) DB::table(SchemaHelper::qualified('security', 'permissions'))->where('code', 'teachers.code')->value('id');
        DB::table(SchemaHelper::qualified('security', 'role_permissions'))->where('permission_id', $permissionId)->delete();
        DB::table(SchemaHelper::qualified('security', 'permissions'))->where('id', $permissionId)->delete();
        Cache::flush();

        $teacherId = (int) $this->postJson('/api/v1/teachers', [
            'academic_year_id' => $yearId,
            'employee_code' => 'T-PC-5',
            'first_name' => 'Old',
            'last_name' => 'Database',
        ], ['X-Idempotency-Key' => 'pc-reg-3'])->assertCreated()->json('data.teacher_id');

        $this->postJson('/api/v1/teachers/'.$teacherId.'/change-employee-code', ['employee_code' => 'T-PC-6'], ['X-Idempotency-Key' => 'pc-chg-3'])
            ->assertOk();
    }

    #[Test]
    public function the_switch_turns_the_fine_permissions_off(): void
    {
        config(['security.fine_permissions' => false]);
        $schoolId = $this->createSchool('SCH-PC-2', 'Catalog School 2');
        $yearId = $this->createAcademicYear('AY-PC-2');
        $seeder = app(SecurityPermissionSeeder::class);
        $seeder->run();
        $roleId = (int) DB::table(SchemaHelper::qualified('security', 'roles'))->where('code', 'teachers_manager')->value('id');
        $permissionId = (int) DB::table(SchemaHelper::qualified('security', 'permissions'))->where('code', 'teachers.code')->value('id');
        DB::table(SchemaHelper::qualified('security', 'role_permissions'))->where(['role_id' => $roleId, 'permission_id' => $permissionId])->delete();

        $this->actingAsTeachersManagerForSchool($schoolId);
        $teacherId = (int) $this->postJson('/api/v1/teachers', [
            'academic_year_id' => $yearId,
            'employee_code' => 'T-PC-3',
            'first_name' => 'Module',
            'last_name' => 'Only',
        ], ['X-Idempotency-Key' => 'pc-reg-2'])->assertCreated()->json('data.teacher_id');

        $this->postJson('/api/v1/teachers/'.$teacherId.'/change-employee-code', ['employee_code' => 'T-PC-4'], ['X-Idempotency-Key' => 'pc-chg-2'])
            ->assertOk();
    }

    /** @return Collection<int, string> */
    private function roleCodes(string $role): Collection
    {
        return DB::table(SchemaHelper::qualified('security', 'role_permissions').' as rp')
            ->join(SchemaHelper::qualified('security', 'roles').' as r', 'r.id', '=', 'rp.role_id')
            ->join(SchemaHelper::qualified('security', 'permissions').' as p', 'p.id', '=', 'rp.permission_id')
            ->where('r.code', $role)
            ->pluck('p.code');
    }
}
