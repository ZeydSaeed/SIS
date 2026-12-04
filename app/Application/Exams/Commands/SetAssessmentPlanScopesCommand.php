<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Domain\Exams\Data\PlanScope;

/** Replace where a draft plan applies (an empty field = any; all empty = the whole school). */
final readonly class SetAssessmentPlanScopesCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        /** @var list<PlanScope> */
        public array $scopes,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
