<?php

namespace Tests\Unit\Security;

use App\Security\Authorization\Permission;
use App\Security\Authorization\PermissionCatalog;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** «المستخدمون والصلاحيات» — the permission catalog (2026-12-09). */
final class PermissionCatalogTest extends TestCase
{
    #[Test]
    public function every_module_permission_is_in_the_catalog_once(): void
    {
        $codes = PermissionCatalog::codes();

        $this->assertSame([], array_values(array_diff(PermissionCatalog::modulePermissions(), $codes)));
        $this->assertSame(count($codes), count(array_unique($codes)));
        foreach (PermissionCatalog::definitions() as $def) {
            $this->assertArrayHasKey($def['module'], PermissionCatalog::MODULES);
            $this->assertNotSame('', $def['name']);
        }
    }

    #[Test]
    public function every_route_target_sensitive_code_and_base_exists(): void
    {
        $codes = array_flip(PermissionCatalog::codes());
        foreach (PermissionCatalog::ROUTES as $pattern => $code) {
            $this->assertArrayHasKey($code, $codes, $pattern);
        }
        foreach (PermissionCatalog::SENSITIVE as $code) {
            $this->assertArrayHasKey($code, $codes, $code);
        }
        foreach (PermissionCatalog::MODULES as $module => $def) {
            if ($def[4] !== null) {
                $this->assertContains($def[4], PermissionCatalog::modulePermissions(), $module);
            }
        }
    }

    #[Test]
    public function a_route_resolves_to_its_most_specific_permission(): void
    {
        $this->assertSame('organization.branches.delete', PermissionCatalog::routePermission('organization.branches.delete'));
        $this->assertSame('organization.branches.manage', PermissionCatalog::routePermission('organization.branches.update'));
        $this->assertSame('grading.gradebook.export', PermissionCatalog::routePermission('exams.transcript.export'));
        $this->assertSame('grading.transcript.view', PermissionCatalog::routePermission('exams.transcript.show'));
        $this->assertSame('timetable.approve', PermissionCatalog::routePermission('timetable.versions.decide'));
        $this->assertSame('timetable.versions.manage', PermissionCatalog::routePermission('timetable.versions.submit'));
        // Routes outside the map keep their own checks only.
        $this->assertNull(PermissionCatalog::routePermission('home'));
        $this->assertNull(PermissionCatalog::routePermission('profile.edit'));
        $this->assertNull(PermissionCatalog::routePermission(null));
    }

    #[Test]
    public function a_module_role_receives_its_modules_fine_permissions_only(): void
    {
        $derived = PermissionCatalog::derivedFor(['teachers.view', 'teachers.manage']);

        $this->assertContains('teachers.delete', $derived);
        $this->assertContains('teachers.assignments', $derived);
        $this->assertNotContains('students.delete', $derived);
        $this->assertNotContains('security.users.view', $derived);
        // The committee is not derived from viewing grades (a teacher), only from approving them.
        $this->assertNotContains('committee.view', PermissionCatalog::derivedFor(['grades.view', 'grades.create']));
        $this->assertContains('committee.view', PermissionCatalog::derivedFor(['grades.finalize']));
        // Fine permissions themselves never derive more.
        $this->assertSame([], PermissionCatalog::derivedFor(['teachers.delete']));
        // admission.* is declared outside Permission::all() — its managers still receive the admission actions.
        $this->assertContains('admission.applications.convert', PermissionCatalog::derivedFor(['admission.view', 'admission.manage']));
    }

    #[Test]
    public function job_roles_expand_and_include_the_bases_their_actions_need(): void
    {
        $this->assertSame(PermissionCatalog::codes(), PermissionCatalog::expand(PermissionCatalog::JOB_ROLES['system_admin'][2]));

        $teacher = PermissionCatalog::withBases(PermissionCatalog::expand(PermissionCatalog::JOB_ROLES['teacher'][2]));
        $this->assertContains('grades.create', $teacher);
        $this->assertContains('grading.gradebook.view', $teacher);
        $this->assertNotContains('grades.finalize', $teacher);
        $this->assertNotContains('security.users.view', $teacher);

        $clerk = PermissionCatalog::withBases(['students.documents.manage']);
        $this->assertContains('students.view', $clerk);

        foreach (PermissionCatalog::JOB_ROLES as $role => [, , $patterns]) {
            foreach ($patterns as $pattern) {
                $this->assertNotSame([], PermissionCatalog::expand([$pattern]), "$role: $pattern");
            }
        }
    }
}
