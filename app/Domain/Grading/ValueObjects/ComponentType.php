<?php

namespace App\Domain\Grading\ValueObjects;

/** exams.assessment_plan_items.component_type — what a component assesses (configurable, not a grading rule). */
enum ComponentType: int
{
    case Theoretical = 1;
    case Practical = 2;
    case Applied = 3;
    case Laboratory = 4;
    case Workshop = 5;
    case Written = 6;
    case Oral = 7;
    case Project = 8;
    case Exercises = 9;
    case Homework = 10;
    case ProfessionalSkills = 11;
    case OccupationalSafety = 12;
    case Continuous = 13;
    case Custom = 99;

    /**
     * The part of a subject (curriculum subject_type: 3 practical, 4 theory) a teacher must be assigned to in order to
     * enter this component; null = any teacher of the subject.
     */
    public function teachingPart(): ?int
    {
        return match ($this) {
            self::Theoretical, self::Written, self::Oral, self::Homework => 4,
            self::Practical, self::Applied, self::Laboratory, self::Workshop, self::Exercises,
            self::ProfessionalSkills, self::OccupationalSafety, self::Project => 3,
            default => null,
        };
    }
}
