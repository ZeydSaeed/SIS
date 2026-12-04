<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Move (or reorder) an item of a draft plan under a parent at a position (0 = first). */
final readonly class MoveAssessmentPlanItemCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public int $itemId,
        public ?int $parentId,
        public int $position,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
