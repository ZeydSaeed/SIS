<?php

namespace App\Domain\Grading\ValueObjects;

/** grading.exemptions.method — what an approved exemption does to the subject result (never 100 by default). */
enum ExemptionMethod: int
{
    /** The subject is left out of the student's result. */
    case Exclude = 1;
    /** The subject takes the mark the approved regulation sets. */
    case FixedScore = 2;
}
