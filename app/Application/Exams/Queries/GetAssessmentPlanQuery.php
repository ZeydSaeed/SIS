<?php

namespace App\Application\Exams\Queries;

final readonly class GetAssessmentPlanQuery
{
    public function __construct(
        public int $schoolId,
        public int $planId,
    ) {}
}
