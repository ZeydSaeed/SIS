<?php

namespace App\Application\Enrollment\Queries;

/** The active subjects of several enrollments («المواد المسندة» of the students chosen on a curriculum page). */
final readonly class ListEnrollmentsSubjectsQuery
{
    /**
     * @param  list<int>  $enrollmentIds
     */
    public function __construct(
        public int $schoolId,
        public array $enrollmentIds,
    ) {}
}
