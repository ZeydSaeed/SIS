<?php

namespace App\Domain\Exams\ValueObjects;

/** exams.assessment_plan_items.kind — the four levels of an assessment plan tree. */
enum PlanItemKind: int
{
    case Group = 1;
    case Exam = 2;
    case Exercise = 3;
    case Part = 4;

    /** @return list<self> the kinds allowed directly under this one */
    public function allowedChildren(): array
    {
        return match ($this) {
            self::Group => [self::Group, self::Exam],
            self::Exam => [self::Exercise],
            self::Exercise => [self::Part],
            self::Part => [],
        };
    }

    public function canBeRoot(): bool
    {
        return $this === self::Group || $this === self::Exam;
    }

    public function hasMaxScore(): bool
    {
        return $this !== self::Group;
    }
}
