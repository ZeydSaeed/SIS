<?php

namespace App\Application\Exams\Results;

use App\Application\Shared\Results\ApplicationResult;

/**
 * Outcome of an assessment-plan command: the plan touched and the items it created (if any). Each command has its own
 * subclass (ARCH-202); the shape is shared because every plan write goes through AssessmentPlanCommandRunner.
 */
abstract readonly class AssessmentPlanResult extends ApplicationResult
{
    /** @param  list<int>  $itemIds */
    final public function __construct(
        bool $success,
        public int $planId = 0,
        public array $itemIds = [],
        array $errors = [],
        array $warnings = [],
        bool $fromIdempotencyCache = false,
    ) {
        parent::__construct($success, $errors, $warnings, $fromIdempotencyCache);
    }

    /** @param  list<int>  $itemIds */
    public static function success(int $planId, array $itemIds = []): static
    {
        return new static(true, $planId, $itemIds);
    }

    /** @param  list<int>  $itemIds */
    public static function fromIdempotency(int $planId, array $itemIds = []): static
    {
        return new static(true, $planId, $itemIds, fromIdempotencyCache: true);
    }
}
