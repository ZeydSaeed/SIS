<?php

namespace App\Domain\Academic\Repositories;

use App\Domain\Academic\Data\TermSnapshot;

interface TermRepositoryInterface
{
    /**
     * @return list<TermSnapshot>
     */
    public function listAll(?int $academicYearId = null): array;

    public function findById(int $id): ?TermSnapshot;

    public function insert(int $academicYearId, string $code, string $name, int $order, string $start, string $end): int;

    /** Code, name, order and dates of a term (active again if it was stopped). */
    public function update(int $id, string $code, string $name, int $order, string $start, string $end): void;

    /** Moves a term's code out of the way (inside one save) before the new codes are written. */
    public function park(int $id): void;

    /** Stops a term (status 2, never deleted); its code is freed. */
    public function stop(int $id, string $code): void;

    /** How many rows of other modules (grades, schemes, exams, results, timetable) refer to the term. */
    public function usage(int $id): int;
}
