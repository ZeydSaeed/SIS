<?php

namespace App\Domain\Grading\ValueObjects;

/** grading.subject_results.status. */
enum SubjectResultStatus: int
{
    case Passed = 1;
    case Failed = 2;
    case Exempt = 3;
    case Incomplete = 4;
    case Absent = 5;
}
