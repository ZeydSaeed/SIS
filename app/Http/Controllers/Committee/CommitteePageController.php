<?php

namespace App\Http\Controllers\Committee;

use App\Application\Committee\Contracts\CommitteeReadPort;
use App\Application\Grading\Queries\GradingQueries;
use App\Http\Support\AcademicYearContextResolver;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Context\SchoolContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «اللجنة الامتحانية» pages (owner's request, 2026-12-09): read only; each route has its catalog permission
 * (EnforceRoutePermission). The lists of places, subjects, periods and teachers are «نظام الدرجات»'s own.
 */
final class CommitteePageController extends CommitteeController
{
    public function __construct(
        CommitteeReadPort $reads,
        SchoolContext $schoolContext,
        AcademicYearContextResolver $years,
        AuthorizationServiceInterface $authorization,
        private readonly GradingQueries $grading,
    ) {
        parent::__construct($reads, $schoolContext, $years, $authorization);
    }

    /** @return array<string, mixed> */
    private function lookups(int $yearId): array
    {
        $l = $this->grading->reads()->lookups($this->schoolId(), $yearId);
        // The read port declares part of what it returns (periods and teachers come too).
        $pick = static fn (array $all, string $key): array => is_array($all[$key] ?? null) ? $all[$key] : [];

        return [
            'subjects' => $pick($l, 'subjects'),
            'classes' => $pick($l, 'classes'),
            'sections' => $pick($l, 'sections'),
            'periods' => $pick($l, 'periods'),
            'teachers' => $pick($l, 'teachers'),
        ];
    }

    /** @return array<string, mixed> */
    private function sheetFilters(Request $request): array
    {
        return [
            'status' => self::idList($request, 'status'),
            'subject_id' => self::idList($request, 'subject_id'),
            'class_id' => self::idList($request, 'class_id'),
            'teacher_id' => self::idList($request, 'teacher_id'),
            'flag' => self::idList($request, 'flag'),
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
        ];
    }

    public function index(Request $request): Response
    {
        return Inertia::render('committee/index', ['committeeShell' => $this->shell($request, $this->yearId($request))]);
    }

    /** «لوحة اللجنة»: the figures, the deadlines and the late sheets first. */
    public function dashboard(Request $request): Response
    {
        $yearId = $this->yearId($request);
        $schoolId = $this->schoolId();

        return Inertia::render('committee/dashboard', [
            'committeeShell' => $this->shell($request, $yearId),
            'deadlines' => $this->reads->deadlines($schoolId, $yearId),
            'late' => $this->reads->sheets($schoolId, $yearId, ['flag' => [1]], 1, 50)['rows'],
        ]);
    }

    public function committees(Request $request): Response
    {
        $yearId = $this->yearId($request);
        $schoolId = $this->schoolId();

        return Inertia::render('committee/committees', [
            'committeeShell' => $this->shell($request, $yearId),
            'committees' => $this->reads->committees($schoolId, $yearId),
            'members' => $this->reads->members($schoolId, $yearId, null),
            'lookups' => $this->lookups($yearId),
        ]);
    }

    public function deadlines(Request $request): Response
    {
        $yearId = $this->yearId($request);
        $schoolId = $this->schoolId();

        return Inertia::render('committee/deadlines', [
            'committeeShell' => $this->shell($request, $yearId),
            'deadlines' => $this->reads->deadlines($schoolId, $yearId),
            'extensions' => $this->reads->extensions($schoolId, $yearId),
            'committees' => $this->reads->committees($schoolId, $yearId),
            'lookups' => $this->lookups($yearId),
        ]);
    }

    /** «متابعة الإدخال» and «التدقيق والاعتماد»: the sheets with their figures, paged on the server. */
    public function monitor(Request $request): Response
    {
        return $this->sheetPage($request, 'committee/monitor');
    }

    public function review(Request $request): Response
    {
        return $this->sheetPage($request, 'committee/review');
    }

    private function sheetPage(Request $request, string $component): Response
    {
        $yearId = $this->yearId($request);
        $schoolId = $this->schoolId();
        $filters = $this->sheetFilters($request);
        $perPage = self::perPage($request);
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->reads->sheets($schoolId, $yearId, $filters, $page, $perPage);

        return Inertia::render($component, [
            'committeeShell' => $this->shell($request, $yearId),
            'filters' => $filters,
            'sheets' => $result['rows'],
            'paging' => ['page' => $page, 'perPage' => $perPage, 'total' => $result['total'], 'lastPage' => max(1, (int) ceil($result['total'] / $perPage))],
            'committees' => $this->reads->committees($schoolId, $yearId),
            'lookups' => $this->lookups($yearId),
        ]);
    }

    public function notices(Request $request): Response
    {
        $yearId = $this->yearId($request);
        $schoolId = $this->schoolId();

        return Inertia::render('committee/notices', [
            'committeeShell' => $this->shell($request, $yearId),
            'notices' => $this->reads->notices($schoolId, $yearId),
            'committees' => $this->reads->committees($schoolId, $yearId),
            'deadlines' => $this->reads->deadlines($schoolId, $yearId),
            'lookups' => $this->lookups($yearId),
        ]);
    }

    /** «تقارير اللجنة»: each teacher's sheets, approvals, lateness, corrections and extensions. */
    public function reports(Request $request): Response
    {
        $yearId = $this->yearId($request);

        return Inertia::render('committee/reports', [
            'committeeShell' => $this->shell($request, $yearId),
            'teachers' => $this->reads->teacherReport($this->schoolId(), $yearId),
        ]);
    }

    /** «تبليغات اللجنة» of the signed-in teacher: the notices sent to them and the year's deadlines. */
    public function inbox(Request $request): Response
    {
        $yearId = $this->yearId($request);
        $teacherId = $this->reads->teacherOfUser($this->actor($request)->id);

        return Inertia::render('committee/inbox', [
            'yearId' => $yearId,
            'inbox' => $teacherId === null ? ['notices' => [], 'deadlines' => []] : $this->reads->inbox($this->schoolId(), $yearId, $teacherId),
            'isTeacher' => $teacherId !== null,
        ]);
    }
}
