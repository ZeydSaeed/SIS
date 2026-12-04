<?php

namespace App\Domain\Grading\Services;

use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\Data\TeacherAssignment;

/**
 * A teacher may enter a mark only where one of their assignments covers it: same subject and branch, and — where the
 * assignment narrows it — the same department, class and section; a component that belongs to a part of the subject
 * (theory / practical) needs an assignment to that part or to the whole subject. A student without a branch is
 * covered by nobody (fail closed).
 */
final class GradingCoverage
{
    /** @param  list<TeacherAssignment>  $assignments */
    public static function covers(array $assignments, StudentPlace $place, int $subjectId, ?int $part): bool
    {
        if ($place->branchId === null) {
            return false;
        }
        foreach ($assignments as $a) {
            if ($a->subjectId === $subjectId
                && $a->branchId === $place->branchId
                && ($a->departmentId === null || $a->departmentId === $place->departmentId)
                && ($a->classId === null || $a->classId === $place->classId)
                && ($a->sectionId === null || $a->sectionId === $place->sectionId)
                && ($part === null || $a->part === null || $a->part === $part)) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<TeacherAssignment>  $assignments */
    public static function coversSection(array $assignments, int $subjectId, int $sectionId, int $classId): bool
    {
        foreach ($assignments as $a) {
            if ($a->subjectId === $subjectId
                && ($a->classId === null || $a->classId === $classId)
                && ($a->sectionId === null || $a->sectionId === $sectionId)) {
                return true;
            }
        }

        return false;
    }
}
