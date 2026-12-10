<?php

namespace Database\Seeders;

use App\Database\SchemaHelper;
use App\Models\User;
use App\Security\Authorization\PermissionCatalog;
use App\Security\Middleware\EnforceRoutePermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SecurityPermissionSeeder extends Seeder
{
    /**
     * The permission catalog (PermissionCatalog, 2026-12-09) and its roles. Additive only, and safe to run again:
     *  - every permission is inserted once (its Arabic name and module kept up to date);
     *  - each module role keeps its config permissions (as before) and receives the fine permissions of its modules
     *    only when they are new — a fine permission an administrator later takes away is not given back;
     *  - each job role receives its permissions when it is created, and the new permissions it matches afterwards.
     */
    public function run(): void
    {
        $rolesTable = SchemaHelper::qualified('security', 'roles');
        $permissionsTable = SchemaHelper::qualified('security', 'permissions');
        $rolePermissionsTable = SchemaHelper::qualified('security', 'role_permissions');

        // ── Permissions ──
        $wanted = [];
        foreach (config('security.permissions', []) as $code => $name) {
            $wanted[$code] = ['name' => $name, 'module' => explode('.', $code)[0]];
        }
        foreach (PermissionCatalog::definitions() as $def) {
            $wanted[$def['code']] = ['name' => $def['name'], 'module' => $def['module']];
        }
        $existing = DB::table($permissionsTable)->get(['id', 'code', 'name', 'module'])->keyBy('code');
        $newCodes = [];
        foreach ($wanted as $code => $row) {
            $have = $existing->get($code);
            if ($have === null) {
                DB::table($permissionsTable)->insert(['code' => $code, 'name' => $row['name'], 'module' => $row['module']]);
                $newCodes[$code] = true;
            } elseif ($have->name !== $row['name'] || $have->module !== $row['module']) {
                DB::table($permissionsTable)->where('id', $have->id)->update(['name' => $row['name'], 'module' => $row['module']]);
            }
        }
        $permissionIds = DB::table($permissionsTable)->pluck('id', 'code')->map(static fn ($id): int => (int) $id)->all();

        // ── Roles ──
        $roles = DB::table($rolesTable)->get(['id', 'code', 'name'])->keyBy('code');
        $role = function (string $code, string $name, ?string $description) use ($rolesTable, &$roles): array {
            $have = $roles->get($code);
            if ($have === null) {
                $id = (int) DB::table($rolesTable)->insertGetId(['code' => $code, 'name' => $name, 'description' => $description, 'is_system' => true]);

                return [$id, true];
            }
            // The old English name made from the code becomes the Arabic one; a name changed on the users page stays.
            if ($have->name === str_replace('_', ' ', ucfirst($code)) && $have->name !== $name) {
                DB::table($rolesTable)->where('id', $have->id)->update(['name' => $name, 'description' => $description]);
            }

            return [(int) $have->id, false];
        };

        $grants = [];
        $isNew = static fn (string $code): bool => isset($newCodes[$code]);
        foreach (config('security.roles', []) as $roleCode => $permissionCodes) {
            [$roleId, $created] = $role($roleCode, PermissionCatalog::BUNDLE_NAMES[$roleCode] ?? str_replace('_', ' ', ucfirst($roleCode)), null);
            $fine = PermissionCatalog::derivedFor($permissionCodes);
            foreach ([...$permissionCodes, ...($created ? $fine : array_filter($fine, $isNew))] as $code) {
                $grants[] = [$roleId, $code];
            }
        }
        foreach (PermissionCatalog::JOB_ROLES as $roleCode => [$name, $description, $patterns]) {
            [$roleId, $created] = $role($roleCode, $name, $description);
            $codes = PermissionCatalog::expand($patterns);
            foreach (PermissionCatalog::withBases($created ? $codes : array_values(array_filter($codes, $isNew))) as $code) {
                $grants[] = [$roleId, $code];
            }
        }

        $rows = [];
        foreach ($grants as [$roleId, $code]) {
            $permissionId = $permissionIds[$code] ?? 0;
            if ($permissionId > 0) {
                $rows[$roleId.':'.$permissionId] = ['role_id' => $roleId, 'permission_id' => $permissionId];
            }
        }
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            DB::table($rolePermissionsTable)->insertOrIgnore($chunk);
        }
        if ($newCodes !== []) {
            Cache::forget(EnforceRoutePermission::SEEDED_CACHE_KEY);
        }
    }

    public function assignRole(User $user, string $roleCode, ?int $schoolId = null): void
    {
        $rolesTable = SchemaHelper::qualified('security', 'roles');
        $userRolesTable = SchemaHelper::qualified('security', 'user_roles');

        $roleId = (int) DB::table($rolesTable)->where('code', $roleCode)->value('id');
        if ($roleId === 0) {
            return;
        }

        DB::table($userRolesTable)->updateOrInsert(
            ['user_id' => $user->id, 'role_id' => $roleId, 'school_id' => $schoolId],
            [
                'user_id' => $user->id,
                'role_id' => $roleId,
                'school_id' => $schoolId,
                'directorate_id' => null,
                'effective_from' => now()->toDateString(),
                'effective_to' => null,
            ],
        );
    }

    public function grantStudentManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'student_manager', $schoolId);
    }

    public function grantStudentViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'student_viewer', $schoolId);
    }

    public function grantEnrollmentManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'enrollment_manager', $schoolId);
    }

    public function grantEnrollmentViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'enrollment_viewer', $schoolId);
    }

    public function grantGradesManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'grades_manager', $schoolId);
    }

    public function grantGradesTeacher(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'grades_teacher', $schoolId);
    }

    public function grantGradesViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'grades_viewer', $schoolId);
    }

    public function grantAttendanceViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'attendance_viewer', $schoolId);
    }

    public function grantAttendanceTeacher(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'attendance_teacher', $schoolId);
    }

    public function grantAttendanceManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'attendance_manager', $schoolId);
    }

    public function grantTimetableManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'timetable_manager', $schoolId);
    }

    public function grantTimetableApprover(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'timetable_approver', $schoolId);
    }

    public function grantResultsViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'results_viewer', $schoolId);
    }

    public function grantResultsManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'results_manager', $schoolId);
    }

    public function grantResultsPublisher(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'results_publisher', $schoolId);
    }

    public function grantPortalResultsViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'portal_results_viewer', $schoolId);
    }

    public function grantPortalScopesManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'portal_scopes_manager', $schoolId);
    }

    public function grantTeachersManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'teachers_manager', $schoolId);
    }

    public function grantTeachersViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'teachers_viewer', $schoolId);
    }

    public function grantPromotionManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'promotion_manager', $schoolId);
    }

    public function grantPromotionViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'promotion_viewer', $schoolId);
    }

    public function grantTransfersManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'transfers_manager', $schoolId);
    }

    public function grantTransfersViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'transfers_viewer', $schoolId);
    }

    public function grantDocumentsManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'documents_manager', $schoolId);
    }

    public function grantDocumentsViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'documents_viewer', $schoolId);
    }

    public function grantFinanceManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'finance_manager', $schoolId);
    }

    public function grantFinanceViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'finance_viewer', $schoolId);
    }

    public function grantCommunicationManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'communication_manager', $schoolId);
    }

    public function grantCommunicationViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'communication_viewer', $schoolId);
    }

    public function grantAuditManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'audit_manager', $schoolId);
    }

    public function grantAuditViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'audit_viewer', $schoolId);
    }

    public function grantWorkflowManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'workflow_manager', $schoolId);
    }

    public function grantWorkflowViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'workflow_viewer', $schoolId);
    }

    public function grantHrManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'hr_manager', $schoolId);
    }

    public function grantHrViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'hr_viewer', $schoolId);
    }

    public function grantHrPayrollManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'hr_payroll_manager', $schoolId);
    }

    public function grantHrPayrollViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'hr_payroll_viewer', $schoolId);
    }

    public function grantVocationalManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'vocational_manager', $schoolId);
    }

    public function grantCurriculumManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'curriculum_manager', $schoolId);
    }

    public function grantCurriculumViewer(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'curriculum_viewer', $schoolId);
    }

    public function grantSchoolManager(User $user, ?int $schoolId = null): void
    {
        $this->run();
        $this->assignRole($user, 'school_manager', $schoolId);
    }
}
