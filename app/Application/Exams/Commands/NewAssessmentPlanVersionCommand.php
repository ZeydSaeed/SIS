<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Start a new editable version of an active or retired plan. */
final readonly class NewAssessmentPlanVersionCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
