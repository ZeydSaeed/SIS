<?php

namespace App\Domain\Grading\Data;

use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/** One subject's current result as the student's standing sees it: the final mark (null = not counted), its maximum and status. */
final readonly class ScoredSubject
{
    public function __construct(
        public int $subjectId,
        public ?string $finalScore,
        public string $maxScore,
        public SubjectResultStatus $status,
    ) {}
}
