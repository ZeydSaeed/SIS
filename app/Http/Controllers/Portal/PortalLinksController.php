<?php

namespace App\Http\Controllers\Portal;

use App\Application\Portal\Commands\SavePortalSettingsCommand;
use App\Application\Portal\Commands\SavePortalSettingsHandler;
use App\Application\Portal\Queries\GetPortalLinksWorkspaceHandler;
use App\Application\Portal\Queries\GetPortalLinksWorkspaceQuery;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Domain\Portal\ValueObjects\PortalScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\SavePortalSettingsRequest;
use App\Http\Support\PortalSession;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\PermissionCatalog;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «البوابات الأكاديمية» (PD-038): the school's portal links as coloured cards (open, copy) and their settings.
 * Seeing the page needs `idcodes.view`; saving the settings needs `idcodes.portals` — both checked here, on the server.
 */
final class PortalLinksController extends Controller
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly AuthorizationServiceInterface $authorization,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function index(Request $request, GetPortalLinksWorkspaceHandler $workspace): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->authorization->userHasPermission($user, 'idcodes.view'), 403);
        // PD-040: the placement (`b`, `d`, `c`, `s` — also the links' restriction) and the other filters, from the
        // address; anything unknown is ignored by the reads.
        $scope = PortalScope::fromQuery($request->query());
        $filters = array_filter([
            'code' => (string) $request->query('code', ''), 'signed' => (string) $request->query('signed', ''),
            'device' => (string) $request->query('device', ''), 'ready' => (string) $request->query('ready', ''),
        ], static fn (string $v): bool => $v !== '');
        $listKind = PortalKind::fromSlug((string) $request->query('list', 'student')) ?? PortalKind::Student;
        // The list pages by the rows the screen holds (as the students' list): 3 on a short screen, up to 100.
        $perPage = max(3, min(100, (int) $request->query('per_page', 25)));
        $data = $workspace->handle(new GetPortalLinksWorkspaceQuery(
            $this->schoolContext->requireId(), $scope, $filters, $listKind, max(1, (int) $request->query('page', 1)), $perPage,
        ));
        abort_if($data['school'] === null, 404);
        $code = $data['school']['code'];
        $narrowed = ! $scope->isEmpty() || $filters !== [];

        return Inertia::render('portals/index', [
            'school' => $data['school']['name'],
            'portals' => array_map(static fn (PortalKind $kind): array => [
                'kind' => $kind->slug(),
                'link' => PortalSession::link($code, $kind, $scope),
                // Narrowed: the group's holders with an active code under every filter; else the school's.
                // The committee desk: the active members of the year's committees (they open it with their teacher code).
                'codes' => $kind === PortalKind::Committee ? $data['committee_members']
                    : ($narrowed ? ($data['grouped'][$kind->slug()] ?? 0) : ($data['codes'][$kind->slug()] ?? 0)),
                'devices' => $data['devices'][$kind->slug()] ?? 0,
                'open' => (bool) $data['settings'][$kind === PortalKind::Student ? 'students_open' : 'teachers_open'],
            ], PortalKind::cases()),
            'settings' => $data['settings'],
            'canManage' => $this->authorization->userHasPermission($user, PermissionCatalog::PORTALS_MANAGE),
            // DEC-086: the coded teachers prepared for entry, and whether this user may prepare them (as the route checks).
            'teachers' => $data['teachers'],
            'canPrepare' => $this->authorization->userHasPermission($user, PermissionCatalog::PORTALS_MANAGE)
                && $this->authorization->userHasPermission($user, 'security.users.create'),
            // PD-040: the filters' options and values, the restricted group's name, and one page of the list.
            'lookups' => $data['lookups'],
            'filters' => $scope->toQuery() + $filters + ['list' => $listKind->slug()],
            'scopeLabel' => $data['scope_label'],
            'people' => [
                'kind' => $listKind->slug(),
                'rows' => $data['list']['rows'],
                'total' => $data['list']['total'],
                'page' => max(1, (int) $request->query('page', 1)),
                'per_page' => $perPage,
            ],
        ]);
    }

    public function update(SavePortalSettingsRequest $request, SavePortalSettingsHandler $handler): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->authorization->userHasPermission($user, PermissionCatalog::PORTALS_MANAGE), 403);
        $result = $handler->handle(new SavePortalSettingsCommand(
            $this->schoolContext->requireId(), $request->validated(), (int) $user->id, (string) $request->header('X-Idempotency-Key'),
        ));
        if ($result->failed()) {
            return back()->with('error', 'flash.portals.not_saved');
        }
        $this->securityAudit->record(SecurityEventType::PrivilegeChanged, 'portal.settings.update', 'success', $user,
            'portals:v'.$result->version, ['from_idempotency' => $result->fromIdempotencyCache]);

        return back()->with('success', 'flash.portals.saved');
    }
}
