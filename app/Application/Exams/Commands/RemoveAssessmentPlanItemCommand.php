<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Remove an item of a draft plan and everything under it. */
final readonly class RemoveAssessmentPlanItemCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public int $itemId,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
