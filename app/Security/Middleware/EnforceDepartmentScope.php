<?php

namespace App\Security\Middleware;

use App\Database\SchemaHelper;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Authorization\Contracts\DepartmentScopeReaderInterface;
use App\Security\Context\DepartmentScope;
use App\Security\Context\SchoolContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * «رئيس القسم» sees his department only (PD-018, 2026-12-10). For a user bound to departments (`security.scopes`):
 *  - the pages that narrow their data to the department (each listed below) open, their `department_id` filter kept
 *    inside the scope;
 *  - a student's own page opens only for a student of the scope;
 *  - every other page of «نظام الدرجات», «النتائج» and «اللجنة الامتحانية» is refused until it learns the scope.
 * A user not bound to a department (and «مدير النظام») passes unchanged; other modules are not touched yet.
 */
final class EnforceDepartmentScope
{
    /** Pages whose reads take `department_id`: the filter is narrowed to the scope. */
    private const NARROWED = [
        'exams.gradebook', 'exams.results', 'exams.results.export',
        // Stage 2 (2026-12-11): their reads take `department_id` too (sheets by their sections' students, results,
        // decisions and reports by the student's department, assignments by theirs or the whole branch's).
        'exams.review', 'exams.dashboard', 'exams.reports', 'exams.assignments', 'exams.decisions', 'results.reports',
    ];

    /** Pages that show no student data (or narrow it themselves to the scope). */
    private const OPEN = [
        'exams.index', 'exams.schemes', 'exams.schemes.show',
        // A redirect: to a student's page (checked there) or to «النتائج النهائية» (narrowed).
        'exams.transcript',
        // «النتائج» board: pictures and links only, no results read.
        'results.index',
        'committee.index', 'committee.dashboard', 'committee.committees', 'committee.deadlines', 'committee.monitor',
        'committee.review', 'committee.notices', 'committee.reports', 'committee.minutes', 'committee.inbox', 'committee.inbox.read',
    ];

    /** A student's page: opens for a student of the scope only. */
    private const ONE_STUDENT = ['exams.transcript.show', 'exams.transcript.export'];

    /** The modules the scope governs so far. */
    private const MODULES = ['exams.', 'results.', 'committee.'];

    public function __construct(
        private readonly DepartmentScopeReaderInterface $reader,
        private readonly DepartmentScope $scope,
        private readonly SchoolContext $schools,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Read again on every request (a worker or a test runs several in one process).
        $this->scope->set(null);
        $user = $request->user();
        $schoolId = $this->schools->id();
        if (! $user instanceof User || $schoolId === null) {
            return $next($request);
        }
        $ids = $this->reader->departmentsOf((int) $user->id, $schoolId);
        $this->scope->set($ids);
        $name = (string) $request->route()?->getName();
        if ($ids === null || ! self::governed($name)) {
            return $next($request);
        }
        if (in_array($name, self::NARROWED, true)) {
            if (str_starts_with($name, 'exams.results') && ! $this->narrowResults($request, $ids)) {
                return $this->refuse($request, $user, $name);
            }
            $raw = $request->query('department_id');
            $asked = array_values(array_filter(array_map('intval', is_array($raw) ? $raw : explode(',', (string) $raw)), static fn (int $v): bool => $v > 0));
            $request->query->set('department_id', implode(',', $this->scope->narrow($asked) ?? []));

            return $next($request);
        }
        if (in_array($name, self::OPEN, true)) {
            return $next($request);
        }
        if (in_array($name, self::ONE_STUDENT, true) && $this->studentInScope($request->route('enrollment'), $ids)) {
            return $next($request);
        }

        return $this->refuse($request, $user, $name);
    }

    private static function governed(string $name): bool
    {
        foreach (self::MODULES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * «النتائج النهائية» for a bound user: its lists are narrowed by `department_id`; what is read by id is not — a
     * subject result by id and a section's preview are dropped, a student opens only from the scope, the decisions
     * sheet and the whole-school student list of the proposal form are refused.
     *
     * @param  list<int>  $ids
     */
    private function narrowResults(Request $request, array $ids): bool
    {
        $partial = (string) $request->header('X-Inertia-Partial-Data', '');
        if ($request->query('sheet') === 'decisions' || preg_match('/(^|,)(students|decisionPreview)(,|$)/', $partial) === 1) {
            return false;
        }
        $request->query->remove('result');
        $request->query->remove('preview');
        if ($request->query('student') !== null && ! $this->studentInScope($request->query('student'), $ids)) {
            $request->query->remove('student');
        }

        return true;
    }

    /** @param  list<int>  $ids */
    private function studentInScope(mixed $enrollment, array $ids): bool
    {
        if (! is_numeric($enrollment) || $ids === []) {
            return false;
        }

        return DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))
            ->where('id', (int) $enrollment)
            ->whereIn('department_id', $ids)
            ->exists();
    }

    private function refuse(Request $request, User $user, string $name): Response
    {
        $this->securityAudit->record(SecurityEventType::PolicyBlock, 'security.department_scope', 'denied', $user, $name, []);
        $message = 'هذه الصفحة لا تتاح لحساب مقيّد بقسم بعد. حسابك يرى بيانات قسمه فقط.';
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message, 'error_code' => 'security.department_scope'], 403);
        }
        if ($request->header('X-Inertia') && ! $request->isMethod('GET')) {
            return back()->withErrors(['permission' => $message])->setStatusCode(303);
        }

        return Inertia::render('errors/school-context', ['message' => $message])->toResponse($request)->setStatusCode(403);
    }
}
