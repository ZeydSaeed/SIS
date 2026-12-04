<?php

namespace App\Application\Academic\Commands;

use App\Application\Contracts\Command;

/**
 * The whole list of an academic year's terms (shared by every school — owner's decision 2026-12-04): rows with an id
 * are changed, rows without one are added, active terms left out are stopped (status 2, never deleted).
 */
final readonly class SaveAcademicTermsCommand implements Command
{
    public function __construct(
        public int $academicYearId,
        /** @var list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}> */
        public array $terms,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
