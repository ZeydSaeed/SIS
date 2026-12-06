<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/**
 * «نشر النتائج للطلاب» (DEC-077, phase 4): a section's calculated results — of one entry period of the scheme
 * (periodId, from the results' traces) or the final result (null) — published as they stand now.
 */
final readonly class PublishGradingResultsCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $sectionId,
        public ?int $periodId,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
