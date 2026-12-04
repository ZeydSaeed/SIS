<?php

namespace App\Application\Exams\Queries;

use App\Application\Exams\Contracts\AssessmentPlanReadRepositoryInterface;
use App\Domain\Exams\Services\PlanScopeResolver;

/** The id of the active plan that applies to a place (most specific scope wins, DEC-064), or null. */
final class ResolveAssessmentPlanHandler
{
    public function __construct(private readonly AssessmentPlanReadRepositoryInterface $reads) {}

    public function handle(ResolveAssessmentPlanQuery $query): ?int
    {
        return PlanScopeResolver::resolve($this->reads->activeCandidates($query->schoolId, $query->academicYearId), $query->place);
    }
}
