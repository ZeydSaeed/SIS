<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Rename a draft plan. */
final readonly class RenameAssessmentPlanCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public string $name,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
        public ?string $schemeType = null,
    ) {}
}
