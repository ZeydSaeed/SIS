<?php

namespace App\Http\Controllers\Results;

use App\Application\Grading\Commands\PublishGradingResultsCommand;
use App\Application\Grading\Commands\PublishGradingResultsHandler;
use App\Application\Grading\Queries\GetGradingPublicationsHandler;
use App\Http\Controllers\Controller;
use App\Http\Requests\Results\PublishGradingResultsRequest;
use App\Http\Support\AcademicYearContextResolver;
use App\Infrastructure\Persistence\Eloquent\TermResultRecord;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «نشر النتائج للطلاب» (owner's request 2026-12-06, DEC-077 phase 4): the teachers enter on /results, «نظام الدرجات»
 * on /exams approves and calculates, and the results are published to the students here — per section, one entry
 * period of the scheme or the final result. Withdrawal is the publications' own (/results/publications/{id}/withdraw).
 */
final class GradingPublicationController extends Controller
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly SecurityAuditLoggerInterface $securityAudit,
        private readonly AcademicYearContextResolver $academicYears,
    ) {}

    public function index(Request $request, GetGradingPublicationsHandler $handler): Response
    {
        $this->authorize('viewOfficial', TermResultRecord::class);
        $user = $request->user();
        assert($user !== null);
        $schoolId = $this->schoolContext->requireId();
        $academicYearId = $this->academicYears->resolve($request->filled('academic_year_id') ? (int) $request->query('academic_year_id') : null);
        $data = $academicYearId === null ? ['sections' => [], 'periods' => [], 'publications' => []] : $handler->handle($schoolId, $academicYearId);

        $this->securityAudit->record(SecurityEventType::ResultsDataAccess, 'results.web.grading_publications', 'allowed', $user, 'result_publications',
            ['sections' => count($data['sections'])]);

        return Inertia::render('results/grading-publications', $data + [
            'filters' => ['academic_year_id' => $academicYearId],
            'can_publish' => $user->can('publish', TermResultRecord::class),
        ]);
    }

    public function store(PublishGradingResultsRequest $request, PublishGradingResultsHandler $handler): RedirectResponse
    {
        $user = $request->user();
        assert($user !== null);
        $period = $request->validated('period_id');
        $out = $handler->handle(new PublishGradingResultsCommand(
            schoolId: $this->schoolContext->requireId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            sectionId: (int) $request->validated('section_id'),
            periodId: $period === null ? null : (int) $period,
            actorUserId: (int) $user->id,
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;

        $this->securityAudit->record(SecurityEventType::ResultsDataModified, 'results.web.grading_publications.publish', ($out['replayed'] ?? false) ? 'replayed' : 'published',
            $user, 'result_publication:'.$out['publication_id'], ['students' => $out['students'], 'results' => $out['results']]);

        return redirect()->back()->with('success', 'grading.flash.published?students='.$out['students']);
    }
}
