<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** «احتساب الكل»: queue the year's calculation for every section (results.calculate). */
final readonly class QueueYearCalculationCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
