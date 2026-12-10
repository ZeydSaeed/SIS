<?php

namespace App\Http\Controllers\Users;

use App\Application\Shared\Results\ApplicationResult;
use App\Application\Users\Commands\CreateTeacherAccountsCommand;
use App\Application\Users\Commands\CreateTeacherAccountsHandler;
use App\Application\Users\Commands\EndUserSessionsCommand;
use App\Application\Users\Commands\EndUserSessionsHandler;
use App\Application\Users\Commands\ResetUserPasswordCommand;
use App\Application\Users\Commands\ResetUserPasswordHandler;
use App\Application\Users\Commands\SaveRoleCommand;
use App\Application\Users\Commands\SaveRoleHandler;
use App\Application\Users\Commands\SaveUserAccountCommand;
use App\Application\Users\Commands\SaveUserAccountHandler;
use App\Application\Users\Commands\SetRolePermissionsCommand;
use App\Application\Users\Commands\SetRolePermissionsHandler;
use App\Application\Users\Commands\SetRolesStatusCommand;
use App\Application\Users\Commands\SetRolesStatusHandler;
use App\Application\Users\Commands\SetUserDepartmentsCommand;
use App\Application\Users\Commands\SetUserDepartmentsHandler;
use App\Application\Users\Commands\SetUserRolesCommand;
use App\Application\Users\Commands\SetUserRolesHandler;
use App\Application\Users\Commands\SetUsersStatusCommand;
use App\Application\Users\Commands\SetUsersStatusHandler;
use App\Application\Users\Queries\UsersQueries;
use App\Application\Users\Results\UsersResult;
use App\Http\Requests\Users\CreateTeacherAccountsRequest;
use App\Http\Requests\Users\EndUserSessionsRequest;
use App\Http\Requests\Users\ResetUserPasswordRequest;
use App\Http\Requests\Users\SaveRoleRequest;
use App\Http\Requests\Users\SaveUserAccountRequest;
use App\Http\Requests\Users\SetRolePermissionsRequest;
use App\Http\Requests\Users\SetRolesStatusRequest;
use App\Http\Requests\Users\SetUserDepartmentsRequest;
use App\Http\Requests\Users\SetUserRolesRequest;
use App\Http\Requests\Users\SetUsersStatusRequest;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The writes of «المستخدمون والصلاحيات»: each builds its command and hands it to its handler; every outcome is
 * recorded in the security audit log (the page's «سجل النشاط»).
 */
final class UsersActionController extends UsersController
{
    public function __construct(
        UsersQueries $queries,
        SchoolContext $schoolContext,
        AuthorizationServiceInterface $authorization,
        private readonly SecurityAuditLoggerInterface $audit,
    ) {
        parent::__construct($queries, $schoolContext, $authorization);
    }

    public function store(SaveUserAccountRequest $request, SaveUserAccountHandler $handler): RedirectResponse
    {
        return $this->saveAccount($request, $handler, null);
    }

    public function update(int $user, SaveUserAccountRequest $request, SaveUserAccountHandler $handler): RedirectResponse
    {
        return $this->saveAccount($request, $handler, $user);
    }

    private function saveAccount(SaveUserAccountRequest $request, SaveUserAccountHandler $handler, ?int $userId): RedirectResponse
    {
        $password = $request->validated('password');
        $result = $handler->handle(new SaveUserAccountCommand(
            schoolId: $this->schoolId(),
            actorId: $this->actor($request)->id,
            userId: $userId,
            name: (string) $request->validated('name'),
            username: (string) $request->validated('username'),
            email: $request->validated('email'),
            phone: $request->validated('phone'),
            staffCode: $request->validated('staff_code'),
            password: is_string($password) && $password !== '' ? $password : null,
            mustChangePassword: (bool) $request->validated('must_change_password', true),
            teacherId: $request->filled('teacher_id') ? (int) $request->validated('teacher_id') : null,
            roleIds: $request->ids('role_ids'),
            idempotencyKey: $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, $userId === null ? 'users.web.account.create' : 'users.web.account.update', $userId === null ? 'users.flash.created' : 'users.flash.updated');
    }

    public function status(SetUsersStatusRequest $request, SetUsersStatusHandler $handler): RedirectResponse
    {
        $status = (int) $request->validated('status');
        $result = $handler->handle(new SetUsersStatusCommand(
            $this->schoolId(), $this->actor($request)->id, $request->ids('user_ids'), $status, $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'users.web.account.status', $status === 1 ? 'users.flash.activated' : 'users.flash.deactivated');
    }

    public function password(ResetUserPasswordRequest $request, ResetUserPasswordHandler $handler): RedirectResponse
    {
        $password = $request->validated('password');
        $result = $handler->handle(new ResetUserPasswordCommand(
            $this->schoolId(), $this->actor($request)->id, $request->ids('user_ids'),
            is_string($password) && $password !== '' ? $password : null,
            (bool) $request->validated('must_change_password', true),
            $request->header('X-Idempotency-Key'),
        ));
        $redirect = $this->respond($request, $result, 'users.web.account.password', 'users.flash.password_reset');
        // The temporary passwords, shown once in the page's window (never logged, never stored in the audit).
        if (! $result->failed() && $result->secrets !== []) {
            $redirect->with('usersSecrets', $result->secrets);
        }

        return $redirect;
    }

    public function sessions(EndUserSessionsRequest $request, EndUserSessionsHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new EndUserSessionsCommand($this->schoolId(), $this->actor($request)->id, $request->ids('user_ids')));

        return $this->respond($request, $result, 'users.web.account.sessions', 'users.flash.sessions_ended');
    }

    public function roles(SetUserRolesRequest $request, SetUserRolesHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new SetUserRolesCommand(
            $this->schoolId(), $this->actor($request)->id, $request->ids('user_ids'),
            $request->ids('add_role_ids'), $request->ids('remove_role_ids'), $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'users.web.account.roles', 'users.flash.roles_saved', [
            'add' => $request->ids('add_role_ids'), 'remove' => $request->ids('remove_role_ids'),
        ]);
    }

    /** «الأقسام» (PD-018): bind the selected accounts to departments of the school, or free them. */
    public function departments(SetUserDepartmentsRequest $request, SetUserDepartmentsHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new SetUserDepartmentsCommand(
            $this->schoolId(), $this->actor($request)->id, $request->ids('user_ids'), $request->ids('department_ids'), $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'users.web.account.departments', 'users.flash.departments_saved', ['departments' => $request->ids('department_ids')]);
    }

    public function storeRole(SaveRoleRequest $request, SaveRoleHandler $handler): RedirectResponse
    {
        return $this->saveRole($request, $handler, null);
    }

    public function updateRole(int $role, SaveRoleRequest $request, SaveRoleHandler $handler): RedirectResponse
    {
        return $this->saveRole($request, $handler, $role);
    }

    private function saveRole(SaveRoleRequest $request, SaveRoleHandler $handler, ?int $roleId): RedirectResponse
    {
        $result = $handler->handle(new SaveRoleCommand(
            $this->actor($request)->id, $roleId, (string) $request->validated('name'), $request->validated('description'),
            $request->filled('copy_from_role_id') ? (int) $request->validated('copy_from_role_id') : null,
            $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, $roleId === null ? 'users.web.role.create' : 'users.web.role.update', $roleId === null ? 'users.flash.role_created' : 'users.flash.role_updated');
    }

    public function roleStatus(SetRolesStatusRequest $request, SetRolesStatusHandler $handler): RedirectResponse
    {
        $active = (bool) $request->validated('active');
        $result = $handler->handle(new SetRolesStatusCommand($this->actor($request)->id, $request->ids('role_ids'), $active, $request->header('X-Idempotency-Key')));

        return $this->respond($request, $result, 'users.web.role.status', $active ? 'users.flash.role_activated' : 'users.flash.role_deactivated');
    }

    public function rolePermissions(int $role, SetRolePermissionsRequest $request, SetRolePermissionsHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new SetRolePermissionsCommand(
            $this->actor($request)->id, $role, array_values(array_map('strval', (array) $request->validated('codes'))), $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, $result, 'users.web.role.permissions', 'users.flash.permissions_saved');
    }

    public function teacherAccounts(CreateTeacherAccountsRequest $request, CreateTeacherAccountsHandler $handler): RedirectResponse
    {
        $ids = $request->ids('teacher_ids');
        $result = $handler->handle(new CreateTeacherAccountsCommand($this->schoolId(), $this->actor($request)->id, $ids === [] ? null : $ids, $request->header('X-Idempotency-Key')));

        return $this->respond($request, $result, 'users.web.teacher_accounts', 'users.flash.teacher_accounts');
    }

    /** @param  array<string, mixed>  $context */
    private function respond(Request $request, ApplicationResult $result, string $action, string $flash, array $context = []): RedirectResponse
    {
        $ids = $result instanceof UsersResult ? $result->ids : [];
        $count = $result instanceof UsersResult ? $result->count : 0;
        $this->audit->record(
            SecurityEventType::PrivilegeChanged,
            $action,
            $result->failed() ? 'denied' : 'success',
            $this->actor($request),
            $ids === [] ? null : (str_contains($action, '.role.') ? 'role:' : 'user:').implode(',', $ids),
            $context + ['count' => $count, 'error' => $result->errors[0] ?? null, 'from_idempotency' => $result->fromIdempotencyCache],
        );
        if ($result->failed()) {
            return back()->with('error', $result->errors[0] ?? 'users.errors.save_failed');
        }

        return back()->with('success', $flash.'?count='.$count);
    }
}
