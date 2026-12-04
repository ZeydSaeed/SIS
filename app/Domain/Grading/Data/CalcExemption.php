<?php

namespace App\Domain\Grading\Data;

use App\Domain\Grading\ValueObjects\ExemptionMethod;

/** An approved exemption that applies to a student and subject. */
final readonly class CalcExemption
{
    public function __construct(
        public int $id,
        public ExemptionMethod $method,
        public ?string $score,
    ) {}
}
