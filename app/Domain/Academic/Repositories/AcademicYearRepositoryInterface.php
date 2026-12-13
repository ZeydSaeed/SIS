<?php

namespace App\Domain\Academic\Repositories;

use App\Domain\Academic\Data\AcademicYearSnapshot;

interface AcademicYearRepositoryInterface
{
    public function findIdByCode(string $code): ?int;

    public function findById(int $id): ?AcademicYearSnapshot;

    /**
     * @return list<AcademicYearSnapshot>
     */
    public function listAll(): array;

    /**
     * @return int New academic year id
     */
    public function insert(
        string $code,
        string $name,
        string $startDate,
        string $endDate,
        bool $isCurrent,
        int $status,
    ): int;

    /** «السنوات الدراسية»: the name and dates of a year (its code never changes). */
    public function update(int $id, string $name, string $startDate, string $endDate): void;

    /** The one current year: this one on, every other off. */
    public function makeCurrent(int $id): void;

    public function setStatus(int $id, int $status): void;

    /** «تلوين»: null clears the abbreviation / colour. */
    public function setAppearance(int $id, ?string $abbreviation, ?int $colorHue): void;
}
