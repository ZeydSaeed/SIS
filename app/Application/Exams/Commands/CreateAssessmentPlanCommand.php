<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Create a plan for a year: blank, from the Iraqi vocational template, or a copy of another plan of the year. */
final readonly class CreateAssessmentPlanCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public string $code,
        public string $name,
        public string $source,
        public ?int $copyFromPlanId,
        public int $monthsPerTerm,
        public int $deliveryMode,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
