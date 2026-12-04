<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Delete a draft scheme that was never used (owner's request, 2026-12-03). */
final readonly class DeleteAssessmentPlanCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
