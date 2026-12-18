<?php

namespace App\Http\Middleware;

use App\Database\SchemaHelper;
use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use App\Http\Support\AcademicYearContextResolver;
use App\Security\Authorization\SchoolScopeService;
use App\Security\Context\SchoolContext;
use App\Support\Ops\OpsWorkspaceBootstrap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'dir' => in_array(substr(app()->getLocale(), 0, 2), ['ar', 'he', 'fa', 'ur'], true) ? 'rtl' : 'ltr',
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Lazy (review 2026-12-11): a partial reload (`only: [...]`) no longer re-queries the schools and the years
            // it did not ask for; a full visit still gets both.
            'schoolContext' => fn () => $this->schoolContextPayload($request),
            'academicYears' => fn () => $this->academicYearsPayload(),
            'academicYearId' => $this->currentAcademicYearId($request),
            // Lazy (18-page-speed.mdc): a partial reload that does not ask for it skips the three existence checks.
            'opsBootstrap' => fn () => $this->opsBootstrapPayload($request),
            // Attendance pages: the fixed side calendar + day card + rail share one server payload.
            'attendanceShell' => fn () => $request->is('attendance', 'attendance/*') ? app(\App\Http\Support\AttendanceShellData::class)->build($request) : null,
            // Leave pages: the side calendar + day card + leave-rate card share one server payload.
            'leaveShell' => fn () => $request->is('leave', 'leave/*') ? app(\App\Http\Support\LeaveShellData::class)->build($request) : null,
            // «النتائج» sub-pages (2026-11-30): the attendance layout — day card + calendar + results summary, and the rail.
            'resultsShell' => fn () => $request->is('results/grading-publications', 'results/entry-window', 'results/links', 'results/teacher-access', 'results/student-view', 'results/teacher-permissions', 'results/appeals', 'results/card-settings', 'results/teacher-view', 'results/entry-progress', 'results/student-access', 'results/student-access/students', 'results/reports')
                ? app(\App\Http\Support\ResultsShellData::class)->build($request)
                : null,
            // The stored settings of the results page being shown (owner's request, 2026-12-01), null = never saved.
            'resultsSettings' => fn () => $request->is('results/*') && $request->user() !== null && ($year = $this->currentAcademicYearId($request)) !== null && app(\App\Security\Context\SchoolContext::class)->id() !== null
                ? app(\App\Application\Results\Queries\GetResultsPageSettingsHandler::class)->handle(new \App\Application\Results\Queries\GetResultsPageSettingsQuery(
                    (int) app(\App\Security\Context\SchoolContext::class)->id(), (int) $year, (string) $request->segment(2),
                ))
                : null,
            // PD-029 (2026-12-14): the school's single-section classes — every page prints such a class without its
            // section letter (`useClassSectionText`). Lazy: a partial reload that does not ask for it skips the query.
            'soleSections' => fn () => $request->user() !== null && app(\App\Security\Context\SchoolContext::class)->id() !== null
                ? app(\App\Application\Enrollment\Queries\ListSoleSectionsHandler::class)->handle(new \App\Application\Enrollment\Queries\ListSoleSectionsQuery(
                    (int) app(\App\Security\Context\SchoolContext::class)->id(),
                    $this->currentAcademicYearId($request),
                ))
                : [],
            // EXAMIS U-02: the «نتائجي» sidebar entry (name only since its page was removed, 2026-12-13) only for viewers the portal results gate admits.
            // R-09: a portal-only account (student / guardian) sees no staff modules in the sidebar.
            ...$this->pageHeadingProps($request),
            'portalNav' => fn () => [
                'results' => $request->user()?->can('viewPortalOfficial') ?? false,
                'portalOnly' => $request->user() !== null && app(\App\Security\Authorization\PortalPartyAccessService::class)->isPortalOnly($request->user()),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'toast' => fn () => $request->session()->get('toast'),
                'workflow' => fn () => $request->session()->get('workflow'),
                'bulkEnroll' => fn () => $request->session()->get('bulkEnroll'),
                'successAction' => fn () => $request->session()->get('successAction'),
                // Timetable engine: what the last write did (id), and the advisor blockers that stopped a generation.
                'engineResult' => fn () => $request->session()->get('engineResult'),
                'engineBlockers' => fn () => $request->session()->get('engineBlockers'),
                // Attendance: the confirmed server outcome of the last sheet / code action (sheet no., version, time, code once).
                'attendanceResult' => fn () => $request->session()->get('attendanceResult'),
                // «المستخدمون»: the temporary passwords of the last reset, shown once (2026-12-09).
                'usersSecrets' => fn () => $request->session()->get('usersSecrets'),
            ],
        ];
    }

    /**
     * «ترويسة الصفحات» (owner's request, 2026-12-18): the school's one heading for every page (single source:
     * organization.page_settings). Sent once — the browser keeps it under `page-heading:{school}:{version}` and the
     * server resends it only when the version (or the school) changes; a partial reload skips it entirely (the page
     * keeps the one it has). Cost on a full visit: one indexed read, memoised for the request.
     *
     * @return array<string, mixed>
     */
    private function pageHeadingProps(Request $request): array
    {
        if ($request->user() === null || $request->header(\Inertia\Support\Header::PARTIAL_COMPONENT) !== null) {
            return [];
        }
        $schoolId = app(SchoolContext::class)->id();
        if ($schoolId === null) {
            return ['pageHeading' => null, 'pageHeadingCanEdit' => false];
        }
        $stored = app(\App\Application\Organization\Contracts\PageHeadingStorePort::class)->find($schoolId);
        $version = $stored['version'] ?? 0;

        return [
            'pageHeading' => \Inertia\Inertia::once(static fn (): array => ['version' => $version, 'template' => $stored['settings'] ?? null])
                ->as("page-heading:{$schoolId}:{$version}"),
            'pageHeadingCanEdit' => fn (): bool => app(\App\Application\Organization\Contracts\PageHeadingAuthorityPort::class)->canEdit((int) $request->user()?->id, $schoolId),
        ];
    }

    /**
     * @return array{schoolId: int|null, schools: list<array{id: int, name: string, code: string}>}
     */
    private function schoolContextPayload(Request $request): array
    {
        $user = $request->user();
        if ($user === null) {
            return ['schoolId' => null, 'schools' => []];
        }

        $schoolId = app(SchoolContext::class)->id();
        $allowed = app(SchoolScopeService::class)->allowedSchoolIds($user);
        $schools = $this->loadSchools($allowed);

        return [
            'schoolId' => $schoolId,
            'schools' => $schools,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, name: string, code: string}>
     */
    private function loadSchools(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $table = SchemaHelper::qualified('organization', 'schools');

        try {
            /** @var list<object{id: int|string, name: string, code: string}> $rows */
            $rows = DB::table($table)
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->get(['id', 'name', 'code'])
                ->all();
        } catch (\Throwable) {
            return array_map(
                static fn (int $id): array => ['id' => $id, 'name' => 'مدرسة #'.$id, 'code' => (string) $id],
                $ids,
            );
        }

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row->id] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'code' => (string) $row->code,
            ];
        }

        $ordered = [];
        foreach ($ids as $id) {
            $ordered[] = $byId[$id] ?? ['id' => $id, 'name' => 'مدرسة #'.$id, 'code' => (string) $id];
        }

        return $ordered;
    }

    /**
     * @return list<array{id: int, name: string, code: string, is_current: bool, start_date: string, end_date: string}>
     */
    private function academicYearsPayload(): array
    {
        try {
            $years = app(AcademicYearRepositoryInterface::class)->listAll();
        } catch (\Throwable) {
            return [];
        }

        return array_map(
            static fn ($year): array => [
                'id' => $year->id,
                'name' => $year->name,
                'code' => $year->code,
                'is_current' => $year->isCurrent,
                'start_date' => substr($year->startDate, 0, 10),
                'end_date' => substr($year->endDate, 0, 10),
            ],
            $years,
        );
    }

    private function currentAcademicYearId(Request $request): ?int
    {
        try {
            return app(AcademicYearContextResolver::class)->resolve(
                $request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null,
                $request,
            );
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{enabled: bool, needed: bool}
     */
    private function opsBootstrapPayload(Request $request): array
    {
        $bootstrap = app(OpsWorkspaceBootstrap::class);
        $user = $request->user();
        $enabled = $bootstrap->isEnabled();

        return [
            'enabled' => $enabled,
            'needed' => $enabled && $user !== null && $bootstrap->isNeeded($user),
        ];
    }
}
