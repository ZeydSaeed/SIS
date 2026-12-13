<?php

namespace App\Domain\Academic\Repositories;

use App\Domain\Academic\Data\YearEventSnapshot;

interface YearEventRepositoryInterface
{
    /** @return list<YearEventSnapshot> in date order */
    public function listForYear(int $academicYearId): array;

    public function insert(int $academicYearId, int $eventType, string $name, string $startDate, string $endDate): int;

    public function update(int $id, int $eventType, string $name, string $startDate, string $endDate): void;

    public function delete(int $id): void;
}
