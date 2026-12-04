<?php

namespace App\Domain\Grading\Data;

use App\Domain\Grading\ValueObjects\AdjustmentType;

/** An approved adjustment (decision mark, authorised addition …) added to a subject result — never over a grade. */
final readonly class CalcAdjustment
{
    public function __construct(
        public int $id,
        public AdjustmentType $type,
        public string $amount,
    ) {}
}
