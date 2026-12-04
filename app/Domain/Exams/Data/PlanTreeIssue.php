<?php

namespace App\Domain\Exams\Data;

/** A reason a plan cannot be activated yet; `itemId` null = the plan as a whole. Codes are exams.plans.issue.*. */
final readonly class PlanTreeIssue
{
    /** @param  array<string, string>  $params */
    public function __construct(
        public string $code,
        public ?int $itemId = null,
        public array $params = [],
    ) {}
}
