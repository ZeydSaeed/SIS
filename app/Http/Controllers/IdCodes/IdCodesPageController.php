<?php

namespace App\Http\Controllers\IdCodes;

use App\Application\Enrollment\Contracts\EnrollmentReadRepositoryInterface;
use App\Application\IdCodes\Commands\AddStaffDutyCommand;
use App\Application\IdCodes\Commands\AddStaffDutyHandler;
use App\Application\IdCodes\Commands\EndStaffDutyCommand;
use App\Application\IdCodes\Commands\EndStaffDutyHandler;
use App\Application\IdCodes\Commands\IssueIdCodesCommand;
use App\Application\IdCodes\Commands\IssueIdCodesHandler;
use App\Application\IdCodes\Commands\RevokeIdCodesCommand;
use App\Application\IdCodes\Commands\RevokeIdCodesHandler;
use App\Application\IdCodes\Commands\SaveIdCodeCategoryCommand;
use App\Application\IdCodes\Commands\SaveIdCodeCategoryHandler;
use App\Application\IdCodes\Queries\GetIdCodeHistoryHandler;
use App\Application\IdCodes\Queries\GetIdCodeHistoryQuery;
use App\Application\IdCodes\Queries\GetIdCodesWorkspaceHandler;
use App\Application\IdCodes\Queries\GetIdCodesWorkspaceQuery;
use App\Application\IdCodes\Results\IdCodeResult;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\IdCodes\ManageIdCodesRequest;
use App\Http\Support\AcademicYearContextResolver;
use App\Http\Support\QueryIdList;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «الأرقام التعريفية» (owner's request, 2026-12-13): codes for students, teachers and staff duties — issue in bulk
 * or for a selection, a new code for one holder, revoke, the duties, and per category its first letter and validity.
 * Thin: authorizes, reads through query handlers, delegates every write to a command handler. Codes never go to
 * the audit trail — only counts.
 */
final class IdCodesPageController extends Controller
{
    /** Default rows per page; the page sends `per_page` to fit the table to the window (as on the other lists). */
    private const PER_PAGE = 25;

    private const TABS = ['students', 'teachers', 'duties', 'settings'];

    /** The duties' cards page sends every duty at once (a school has few). */
    private const DUTY_CARDS_MAX = 1000;

    public function __construct(
        private readonly SchoolContext $school,
        private readonly AcademicYearContextResolver $academicYears,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function index(
        Request $request,
        GetIdCodesWorkspaceHandler $workspace,
        GetIdCodeHistoryHandler $history,
        EnrollmentReadRepositoryInterface $enrollmentReads,
    ): Response {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('viewIdCodes'), 403);
        $schoolId = $this->school->requireId();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'students';
        $kind = IdCodeKind::fromSlug($tab) ?? IdCodeKind::Student;
        $state = (string) $request->query('state', 'all');
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $page = max(1, $request->integer('page', 1));
        $perPage = max(5, min(100, $request->integer('per_page', self::PER_PAGE)));
        // The placement filters of the students / teachers tabs (2026-12-17): the year's branch, department, class, section.
        $placed = $kind !== IdCodeKind::Duty && $tab !== 'settings';
        $yearId = $placed ? $this->academicYears->resolve(null, $request) : null;
        $placement = [
            'branch_id' => $placed ? QueryIdList::from($request, 'branch_id') : [],
            'department_id' => $placed ? QueryIdList::from($request, 'department_id') : [],
            'class_id' => $placed ? QueryIdList::from($request, 'class_id') : [],
            'section_id' => $placed ? QueryIdList::from($request, 'section_id') : [],
        ];
        $data = $workspace->handle(new GetIdCodesWorkspaceQuery(
            $schoolId,
            $kind->value,
            $state,
            $search,
            $page,
            $perPage,
            now()->format('Y-m-d'),
            $yearId,
            $placement['branch_id'],
            $placement['department_id'],
            $placement['class_id'],
            $placement['section_id'],
        ));
        $options = $placed ? $enrollmentReads->listFilterOptions($schoolId, $yearId) : null;

        return Inertia::render('id-codes/index', [
            'tab' => $tab,
            'categories' => $data['categories'],
            'holders' => $data['holders']['rows'],
            'counts' => $data['holders']['counts'],
            'total' => $data['holders']['total'],
            'page' => $page,
            'per_page' => $perPage,
            'people' => $data['people'],
            'letters' => $data['letters'],
            'filters' => ['state' => in_array($state, GetIdCodesWorkspaceQuery::STATES, true) ? $state : 'all', 'search' => $search] + $placement,
            'filterOptions' => $options === null ? null : [
                'branches' => $options['branches'],
                'departments' => $options['departments'],
                'classes' => $options['classes'],
                'sections' => $options['sections'],
            ],
            'inline_limit' => IssueIdCodesHandler::INLINE_LIMIT,
            // «السجل» of one holder, loaded only on request (Inertia partial reload).
            'history' => Inertia::optional(fn (): array => $history->handle(new GetIdCodeHistoryQuery(
                $schoolId,
                $kind->value,
                max(0, $request->integer('holder')),
            ))),
            'authorization' => [
                'can_manage' => $user->can('manageIdCodes'),
            ],
        ]);
    }

    /**
     * «البطاقات التعريفية للمناصب والواجبات» (owner's request, 2026-12-18): the duties' cards, on the same cards page as
     * the teachers' and the students'. The same read as the duties tab (one source); duties are few, so all of them
     * (bounded) are sent and filtered on the page, as the teachers' cards.
     */
    public function dutyCards(Request $request, GetIdCodesWorkspaceHandler $workspace): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('viewIdCodes'), 403);
        $schoolId = $this->school->requireId();
        $data = $workspace->handle(new GetIdCodesWorkspaceQuery($schoolId, IdCodeKind::Duty->value, 'all', '', 1, self::DUTY_CARDS_MAX, now()->format('Y-m-d')));

        return Inertia::render('id-codes/duty-cards', [
            'cards' => $data['holders']['rows'],
            'categories' => array_values(array_filter($data['categories'], static fn (array $c): bool => $c['kind'] === IdCodeKind::Duty->value)),
            'link' => route('login'),
        ]);
    }

    public function issue(ManageIdCodesRequest $request, IssueIdCodesHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new IssueIdCodesCommand(
            schoolId: $this->school->requireId(),
            kind: $request->kind(),
            target: (string) $request->validated('target'),
            ids: $request->ids(),
            academicYearId: $this->academicYears->resolve(null, $request),
            actorId: $this->actorId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ));

        return $this->respond($request, 'idcodes.web.issue', $result->queued ? 'flash.idCodes.queued' : 'flash.idCodes.issued', $result);
    }

    public function revoke(ManageIdCodesRequest $request, RevokeIdCodesHandler $handler): RedirectResponse
    {
        return $this->respond($request, 'idcodes.web.revoke', 'flash.idCodes.revoked', $handler->handle(new RevokeIdCodesCommand(
            schoolId: $this->school->requireId(),
            kind: $request->kind(),
            ids: $request->ids(),
            actorId: $this->actorId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        )));
    }

    public function storeCategory(ManageIdCodesRequest $request, SaveIdCodeCategoryHandler $handler): RedirectResponse
    {
        return $this->respond($request, 'idcodes.web.categories.store', 'flash.idCodes.categorySaved', $handler->handle($this->categoryCommand($request, null)));
    }

    public function updateCategory(ManageIdCodesRequest $request, int $category, SaveIdCodeCategoryHandler $handler): RedirectResponse
    {
        return $this->respond($request, 'idcodes.web.categories.update', 'flash.idCodes.categorySaved', $handler->handle($this->categoryCommand($request, $category)));
    }

    public function storeDuty(ManageIdCodesRequest $request, AddStaffDutyHandler $handler): RedirectResponse
    {
        $yearId = $this->academicYears->resolve(null, $request);
        if ($yearId === null) {
            return redirect()->back()->withErrors(['id_codes' => 'idcodes.year_required']);
        }

        return $this->respond($request, 'idcodes.web.duties.store', 'flash.idCodes.dutyAdded', $handler->handle(new AddStaffDutyCommand(
            schoolId: $this->school->requireId(),
            academicYearId: $yearId,
            categoryId: (int) $request->validated('category_id'),
            personType: (string) $request->validated('person_type'),
            personId: (int) $request->validated('person_id'),
            title: $request->validated('title') !== null ? (string) $request->validated('title') : null,
            effectiveFrom: (string) $request->validated('effective_from'),
            issueCode: $request->boolean('issue_code'),
            actorId: $this->actorId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        )));
    }

    public function endDuty(ManageIdCodesRequest $request, int $duty, EndStaffDutyHandler $handler): RedirectResponse
    {
        return $this->respond($request, 'idcodes.web.duties.end', 'flash.idCodes.dutyEnded', $handler->handle(new EndStaffDutyCommand(
            schoolId: $this->school->requireId(),
            dutyId: $duty,
            effectiveTo: (string) $request->validated('effective_to'),
            actorId: $this->actorId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        )));
    }

    private function categoryCommand(ManageIdCodesRequest $request, ?int $category): SaveIdCodeCategoryCommand
    {
        $value = $request->validated('validity_value');

        return new SaveIdCodeCategoryCommand(
            schoolId: $this->school->requireId(),
            categoryId: $category,
            kind: (int) $request->validated('kind'),
            name: (string) $request->validated('name'),
            prefix: (string) $request->validated('prefix'),
            roleCode: $request->validated('role_code') !== null ? (string) $request->validated('role_code') : null,
            validityMode: (int) $request->validated('validity_mode'),
            validityValue: $value !== null ? (int) $value : null,
            renewOnPromotion: $request->boolean('renew_on_promotion'),
            active: $request->has('is_active') ? $request->boolean('is_active') : true,
            actorId: $this->actorId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        );
    }

    private function actorId(Request $request): int
    {
        $user = $request->user();
        assert($user instanceof User);

        return (int) $user->getKey();
    }

    private function respond(Request $request, string $auditAction, string $flash, IdCodeResult $result): RedirectResponse
    {
        if ($result->failed()) {
            return redirect()->back()->withErrors(['id_codes' => $result->errors[0] ?? 'idcodes.failed']);
        }
        $user = $request->user();
        assert($user instanceof User);
        $this->securityAudit->record(
            SecurityEventType::AcademicDataModified,
            $auditAction,
            'success',
            $user,
            'school:'.$this->school->requireId(),
            ['count' => $result->count, 'queued' => $result->queued, 'from_idempotency' => $result->fromIdempotencyCache],
        );

        return redirect()->back()->with('success', $flash);
    }
}
