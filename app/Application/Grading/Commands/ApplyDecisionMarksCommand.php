<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** «تطبيق قرار الدرجات» on one section: the year's decision marks, worked out again from the approved marks. */
final readonly class ApplyDecisionMarksCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $sectionId,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
