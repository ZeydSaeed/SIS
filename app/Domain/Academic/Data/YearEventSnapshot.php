<?php

namespace App\Domain\Academic\Data;

/** One dated item of a year besides terms and holidays (exam period, registration, occasion, other). */
final readonly class YearEventSnapshot
{
    public function __construct(
        public int $id,
        public int $academicYearId,
        public int $eventType,
        public string $name,
        public string $startDate,
        public string $endDate,
    ) {}
}
