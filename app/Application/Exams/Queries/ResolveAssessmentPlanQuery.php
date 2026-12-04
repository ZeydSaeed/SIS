<?php

namespace App\Application\Exams\Queries;

use App\Domain\Exams\Data\PlanPlace;

final readonly class ResolveAssessmentPlanQuery
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public PlanPlace $place,
    ) {}
}
