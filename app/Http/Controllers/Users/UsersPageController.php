<?php

namespace App\Http\Controllers\Users;

use App\Application\Users\Queries\UsersQueries;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «المستخدمون والصلاحيات» pages (owner's request, 2026-12-09): read only. Each route has its catalog permission
 * (EnforceRoutePermission); the data comes from the Application layer.
 */
final class UsersPageController extends UsersController
{
    /** The home: the sections as coloured cards beside the share bar (as «نظام الدرجات»). */
    public function index(Request $request): Response
    {
        return Inertia::render('users/index', ['usersShell' => $this->shell($request)]);
    }

    public function list(Request $request): Response
    {
        $filters = [
            'status' => self::idList($request, 'status'),
            'role_id' => self::idList($request, 'role_id'),
            'kind' => self::idList($request, 'kind'),
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
        ];
        $perPage = UsersQueries::perPage(is_numeric($request->query('per_page')) ? (int) $request->query('per_page') : null);
        $page = max(1, (int) $request->query('page', 1));
        $schoolId = $this->schoolId();
        $result = $this->queries->reads()->users($schoolId, $filters, $page, $perPage);

        return Inertia::render('users/list', [
            'usersShell' => $this->shell($request),
            'filters' => $filters,
            'users' => $result['rows'],
            'paging' => ['page' => $page, 'perPage' => $perPage, 'total' => $result['total'], 'lastPage' => max(1, (int) ceil($result['total'] / $perPage))],
            'roles' => $this->queries->reads()->roles($schoolId),
            // «الأقسام» (PD-018): what an account may be bound to.
            'departments' => $this->queries->reads()->departments($schoolId),
            // The teachers a new or edited account may stand for (those without an account).
            'teachers' => array_values(array_filter($this->queries->reads()->teachers($schoolId, []), static fn (array $t): bool => $t['user_id'] === null)),
        ]);
    }

    public function roles(Request $request): Response
    {
        $schoolId = $this->schoolId();
        $roleId = is_numeric($request->query('role')) ? (int) $request->query('role') : null;

        return Inertia::render('users/roles', [
            'usersShell' => $this->shell($request),
            'roles' => $this->queries->reads()->roles($schoolId),
            'catalog' => $this->queries->reads()->catalog(),
            'opened' => $roleId === null ? null : ['id' => $roleId, 'codes' => $this->queries->reads()->rolePermissions($roleId)],
            'filters' => ['kind' => self::idList($request, 'kind'), 'status' => self::idList($request, 'status')],
        ]);
    }

    public function permissions(Request $request): Response
    {
        return Inertia::render('users/permissions', [
            'usersShell' => $this->shell($request),
            'catalog' => $this->queries->reads()->catalog(),
            'roles' => $this->queries->reads()->roles($this->schoolId()),
        ]);
    }

    public function teachers(Request $request): Response
    {
        $filters = ['account' => self::idList($request, 'account'), 'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100)];

        return Inertia::render('users/teachers', [
            'usersShell' => $this->shell($request),
            'filters' => $filters,
            'teachers' => $this->queries->reads()->teachers($this->schoolId(), $filters),
        ]);
    }

    public function activity(Request $request): Response
    {
        $filters = ['kind' => self::idList($request, 'kind'), 'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100)];
        $perPage = UsersQueries::perPage(is_numeric($request->query('per_page')) ? (int) $request->query('per_page') : null, 50);
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->queries->reads()->activity($this->schoolId(), $filters, $page, $perPage);

        return Inertia::render('users/activity', [
            'usersShell' => $this->shell($request),
            'filters' => $filters,
            'events' => $result['rows'],
            'paging' => ['page' => $page, 'perPage' => $perPage, 'total' => $result['total'], 'lastPage' => max(1, (int) ceil($result['total'] / $perPage))],
        ]);
    }
}
