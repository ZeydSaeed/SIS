<?php

namespace App\Domain\Grading\Data;

use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/** The result of calculating one student's subject: scores, status, failed components and the full trace. */
final readonly class SubjectCalculation
{
    /**
     * @param  list<int>  $failedComponents  items with their own pass score that were not reached
     * @param  array<string, mixed>  $trace
     */
    public function __construct(
        public ?string $rawScore,
        public string $adjustmentTotal,
        public ?string $finalScore,
        public string $maxScore,
        public string $passScore,
        public SubjectResultStatus $status,
        public array $failedComponents,
        public string $fingerprint,
        public array $trace,
    ) {}
}
