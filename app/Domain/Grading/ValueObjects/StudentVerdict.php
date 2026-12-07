<?php

namespace App\Domain\Grading\ValueObjects;

/**
 * «النتيجة النهائية للطالب» (owner's rule, 2026-12-07 — DEC-078): from the number of subjects not passed.
 * No failed subject = ناجح; one or two = مكمل (resits them); three or more = راسب. A student with any subject still
 * incomplete has no verdict yet.
 */
enum StudentVerdict: int
{
    case Passed = 1;
    case Resit = 2;
    case Failed = 3;
    case Incomplete = 4;

    /** The most subjects a student may resit (owner's rule: one or two). */
    public const MAX_RESIT = 2;

    public static function of(int $failedSubjects, bool $incomplete = false): self
    {
        if ($incomplete) {
            return self::Incomplete;
        }

        return match (true) {
            $failedSubjects <= 0 => self::Passed,
            $failedSubjects <= self::MAX_RESIT => self::Resit,
            default => self::Failed,
        };
    }

    /** Whether this verdict is better for the student than the other (ناجح › مكمل › راسب; incomplete is never better). */
    public function betterThan(self $other): bool
    {
        if ($this === self::Incomplete || $other === self::Incomplete) {
            return false;
        }

        return $this->value < $other->value;
    }
}
