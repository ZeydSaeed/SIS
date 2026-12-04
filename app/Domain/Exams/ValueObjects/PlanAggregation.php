<?php

namespace App\Domain\Exams\ValueObjects;

/** How a group combines its children: average, plain sum, weighted by each child's weight (total 100), or a function («دالة», PlanFunction). */
enum PlanAggregation: int
{
    case Mean = 1;
    case Sum = 2;
    case Weighted = 3;
    case Formula = 4;
}
