<?php

namespace App\Domain\Grading\ValueObjects;

/** One cell of a gradebook: a score, absent (counts 0), absent with excuse (left out), or nothing entered. */
enum MarkState: string
{
    case Scored = 'scored';
    case Absent = 'absent';
    case Excused = 'excused';
    case Missing = 'missing';
}
