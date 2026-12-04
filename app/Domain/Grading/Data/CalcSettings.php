<?php

namespace App\Domain\Grading\Data;

/**
 * The plan settings a calculation uses. `passScore` is absolute (on the subject's maximum); when the plan has none,
 * `subjectPassGrade` (curriculum.subjects.pass_grade, out of 100) is scaled to the maximum.
 */
final readonly class CalcSettings
{
    public function __construct(
        public ?string $passScore,
        public string $subjectPassGrade = '50.00',
        public int $decimals = 2,
        public ?string $decisionCap = null,
    ) {}
}
