<?php

namespace App\Http\Controllers\Academic;

use App\Application\Academic\Commands\ChangeAcademicYearStatusCommand;
use App\Application\Academic\Commands\ChangeAcademicYearStatusHandler;
use App\Application\Academic\Commands\MakeAcademicYearCurrentCommand;
use App\Application\Academic\Commands\MakeAcademicYearCurrentHandler;
use App\Application\Academic\Commands\SaveAcademicYearCommand;
use App\Application\Academic\Commands\SaveAcademicYearHandler;
use App\Application\Academic\Commands\UpdateAcademicYearAppearanceCommand;
use App\Application\Academic\Commands\UpdateAcademicYearAppearanceHandler;
use App\Application\Academic\Queries\GetAcademicYearCalendarHandler;
use App\Application\Academic\Queries\GetAcademicYearCalendarQuery;
use App\Application\Academic\Queries\GetAcademicYearCopyHandler;
use App\Application\Academic\Queries\GetAcademicYearCopyQuery;
use App\Application\Academic\Queries\GetAcademicYearOverviewHandler;
use App\Application\Academic\Queries\GetAcademicYearOverviewQuery;
use App\Application\Academic\Results\AcademicYearResult;
use App\Application\Shared\Commands\DeleteRecordCommand;
use App\Application\Shared\Commands\DeleteRecordHandler;
use App\Domain\Academic\Services\DefaultTermPlan;
use App\Domain\Academic\ValueObjects\AcademicYearStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\ManageAcademicYearRequest;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «السنوات الدراسية» (owner's requests, 2026-12-13): the list of years (states, colours, safe delete, current year)
 * and each year's own page — its terms (one or more), its breaks (holidays shared by every school) and its other
 * dated items. Thin: authorizes, reads through query handlers, delegates every write to a command handler.
 */
final class AcademicYearPageController extends Controller
{
    public function __construct(
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function index(Request $request, GetAcademicYearOverviewHandler $overview): Response
    {
        $user = $this->viewer($request);
        $state = AcademicYearStatus::tryFrom((int) $request->query('state', 0))?->value;
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $result = $overview->handle(new GetAcademicYearOverviewQuery($state, $search));

        return Inertia::render('organization/academic-years', [
            'years' => $result['rows'],
            'counts' => $result['counts'],
            'total' => $result['total'],
            'filters' => ['state' => $state, 'search' => $search],
            'authorization' => ['can_manage' => $user->can('manageDirectorates')],
        ]);
    }

    /** The new year's page — blank with two default terms, or «نسخ السنة» from `?from=`. */
    public function create(Request $request, GetAcademicYearCopyHandler $copy): Response
    {
        $user = $this->viewer($request);
        abort_unless($user->can('manageDirectorates'), 403);
        $from = $request->integer('from');
        $draft = $from > 0 ? $copy->handle(new GetAcademicYearCopyQuery($from)) : null;

        return $this->yearPage($request, $draft, null);
    }

    public function show(Request $request, int $year, GetAcademicYearCalendarHandler $calendar): Response
    {
        $this->viewer($request);
        $found = $calendar->handle(new GetAcademicYearCalendarQuery($year));
        abort_if($found === null, 404);

        return $this->yearPage($request, $found, $year);
    }

    public function store(ManageAcademicYearRequest $request, SaveAcademicYearHandler $handler): RedirectResponse
    {
        $result = $handler->handle($this->saveCommand($request, null));
        if ($result->success && $result->id !== null) {
            $this->audit($request, 'academic.web.years.store', $result);

            return redirect('/organization/academic-years/'.$result->id)->with('success', 'flash.academicYears.created');
        }

        return $this->respond($request, 'academic.web.years.store', 'flash.academicYears.created', $result);
    }

    public function update(ManageAcademicYearRequest $request, int $year, SaveAcademicYearHandler $handler): RedirectResponse
    {
        return $this->respond($request, 'academic.web.years.update', 'flash.academicYears.updated', $handler->handle($this->saveCommand($request, $year)));
    }

    public function status(ManageAcademicYearRequest $request, ChangeAcademicYearStatusHandler $handler): RedirectResponse
    {
        return $this->respond($request, 'academic.web.years.status', 'flash.academicYears.statusChanged', $handler->handle(new ChangeAcademicYearStatusCommand(
            academicYearIds: $request->ids(),
            status: (int) $request->validated('year_status'),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        )));
    }

    public function appearance(ManageAcademicYearRequest $request, UpdateAcademicYearAppearanceHandler $handler): RedirectResponse
    {
        $hue = $request->validated('color_hue');

        return $this->respond($request, 'academic.web.years.appearance', 'flash.appearance.updated', $handler->handle(new UpdateAcademicYearAppearanceCommand(
            academicYearIds: $request->ids(),
            abbreviation: $request->validated('abbreviation') !== null ? (string) $request->validated('abbreviation') : null,
            colorHue: $hue !== null ? (int) $hue : null,
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        )));
    }

    public function makeCurrent(ManageAcademicYearRequest $request, int $year, MakeAcademicYearCurrentHandler $handler): RedirectResponse
    {
        $result = $handler->handle(new MakeAcademicYearCurrentCommand(
            academicYearId: $year,
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ));
        if ($result->success && $request->hasSession()) {
            // The user's own year context follows the new current year.
            $request->session()->put('current_academic_year_id', $year);
        }

        return $this->respond($request, 'academic.web.years.current', 'flash.academicYears.madeCurrent', $result);
    }

    /** «حذف» — safe delete of one or several years (all or nothing; refused with the reason while anything uses one). */
    public function destroy(ManageAcademicYearRequest $request, DeleteRecordHandler $handler, SchoolContext $school): RedirectResponse
    {
        $ids = $request->ids();
        $result = $handler->handle(new DeleteRecordCommand('academic_year', $school->requireId(), $ids[0], $ids));
        if ($result->failed()) {
            return redirect()->back()->withErrors(['academic_year' => $result->errors[0]]);
        }
        $user = $request->user();
        assert($user !== null);
        $this->securityAudit->record(SecurityEventType::AcademicDataModified, 'academic.web.years.delete', 'deleted', $user, 'academic_year:'.implode(',', $ids));

        return redirect('/organization/academic-years')->with('success', 'flash.academicYears.deleted');
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user !== null && ($user->can('manageSchools') || $user->can('manageDirectorates')), 403);

        return $user;
    }

    /** @param  array<string, mixed>|null  $calendar */
    private function yearPage(Request $request, ?array $calendar, ?int $yearId): Response
    {
        $user = $request->user();
        assert($user !== null);

        return Inertia::render('organization/academic-year', [
            'year_id' => $yearId,
            'calendar' => $calendar,
            'default_terms' => $calendar === null ? DefaultTermPlan::template() : null,
            'authorization' => ['can_manage' => $user->can('manageDirectorates')],
        ]);
    }

    private function saveCommand(ManageAcademicYearRequest $request, ?int $year): SaveAcademicYearCommand
    {
        $calendar = $request->calendar();

        return new SaveAcademicYearCommand(
            academicYearId: $year,
            code: $year === null ? (string) $request->validated('code') : '',
            name: (string) $request->validated('name'),
            startDate: (string) $request->validated('start_date'),
            endDate: (string) $request->validated('end_date'),
            status: (int) $request->validated('year_status'),
            makeCurrent: $request->boolean('make_current'),
            terms: $calendar['terms'],
            breaks: $calendar['breaks'],
            events: $calendar['events'],
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        );
    }

    private function respond(Request $request, string $auditAction, string $flash, AcademicYearResult $result): RedirectResponse
    {
        if ($result->failed()) {
            return redirect()->back()->withErrors(['academic_year' => $result->errors[0] ?? 'academic.year_failed']);
        }
        $this->audit($request, $auditAction, $result);

        return redirect()->back()->with('success', $flash);
    }

    private function audit(Request $request, string $auditAction, AcademicYearResult $result): void
    {
        $user = $request->user();
        assert($user !== null);
        $this->securityAudit->record(
            SecurityEventType::AcademicDataModified,
            $auditAction,
            'success',
            $user,
            'academic_year:'.$result->id,
            ['from_idempotency' => $result->fromIdempotencyCache],
        );
    }
}
