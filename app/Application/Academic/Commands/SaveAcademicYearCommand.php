<?php

namespace App\Application\Academic\Commands;

use App\Application\Contracts\Command;

/**
 * «السنوات الدراسية» › the year's page: the year with its whole calendar — terms (one or more), breaks (holidays
 * shared by every school) and other items. `academicYearId` null = add; the code is set once, at creation. Each
 * list is the whole list: rows with an id are changed, rows without one are added, rows left out are removed
 * (a term in use is kept — the save is refused).
 */
final readonly class SaveAcademicYearCommand implements Command
{
    public function __construct(
        public ?int $academicYearId,
        public string $code,
        public string $name,
        public string $startDate,
        public string $endDate,
        public int $status,
        public bool $makeCurrent,
        /** @var list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}> */
        public array $terms,
        /** @var list<array{id: ?int, name: string, type: int, start: string, end: string}> */
        public array $breaks,
        /** @var list<array{id: ?int, name: string, type: int, start: string, end: string}> */
        public array $events,
        public string $idempotencyKey,
    ) {}
}
