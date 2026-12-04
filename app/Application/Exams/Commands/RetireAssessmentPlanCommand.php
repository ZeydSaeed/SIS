<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Retire an active plan (it stays on record with its effective_to). */
final readonly class RetireAssessmentPlanCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
