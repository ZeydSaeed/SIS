<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Activate (freeze) a complete draft plan; an older active version of the same code is retired. */
final readonly class ActivateAssessmentPlanCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
