<?php

namespace App\Http\Controllers\Portal;

use App\Application\Users\Commands\PrepareTeacherPortalAccountsCommand;
use App\Application\Users\Commands\PrepareTeacherPortalAccountsHandler;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\PermissionCatalog;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * «تجهيز المدرسين للإدخال» (DEC-086): creates the coded teachers' internal accounts so their code portal can enter
 * marks. It creates accounts that hold a role, so it needs both the portals' permission and «إضافة مستخدم جديد» —
 * checked here, on the server. Thin: the handler owns the rules and the transaction.
 */
final class PortalTeacherAccountsController extends Controller
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly AuthorizationServiceInterface $authorization,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function prepare(Request $request, PrepareTeacherPortalAccountsHandler $handler): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User
            && $this->authorization->userHasPermission($user, PermissionCatalog::PORTALS_MANAGE)
            && $this->authorization->userHasPermission($user, 'security.users.create'), 403);
        $result = $handler->handle(new PrepareTeacherPortalAccountsCommand(
            $this->schoolContext->requireId(), (int) $user->id, (string) $request->header('X-Idempotency-Key'),
        ));
        if ($result->failed()) {
            return back()->with('error', 'flash.portals.'.str_replace('users.errors.', '', $result->errors[0] ?? 'not_prepared'));
        }
        $this->securityAudit->record(SecurityEventType::PrivilegeChanged, 'portal.teachers.prepare', 'success', $user,
            'portal_teacher_accounts', ['created' => $result->count, 'from_idempotency' => $result->fromIdempotencyCache]);

        return back()->with('success', 'flash.portals.teachers_prepared?count='.($result->count));
    }
}
