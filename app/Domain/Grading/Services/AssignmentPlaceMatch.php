<?php

namespace App\Domain\Grading\Services;

/**
 * Whether a teaching assignment reaches a place (DEC-077): the same branch, and the assignment's specialization, class
 * and section when it names them (null = all of them).
 */
final class AssignmentPlaceMatch
{
    /**
     * @param  array{branch_id: int, department_id: ?int, class_id: ?int, section_id: ?int}  $assignment
     * @param  array{branch_id: int, department_id: ?int, class_id: int, section_id: int}  $place
     */
    public static function covers(array $assignment, array $place): bool
    {
        return $assignment['branch_id'] === $place['branch_id']
            && self::same($assignment['department_id'], $place['department_id'])
            && self::same($assignment['class_id'], $place['class_id'])
            && self::same($assignment['section_id'], $place['section_id']);
    }

    private static function same(?int $wanted, ?int $actual): bool
    {
        return $wanted === null || $wanted === $actual;
    }
}
