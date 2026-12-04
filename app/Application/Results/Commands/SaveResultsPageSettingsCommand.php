<?php

namespace App\Application\Results\Commands;

use App\Application\Contracts\Command;

/** Save the settings of one «النتائج» page for a school and academic year (owner's request, 2026-12-01). */
final readonly class SaveResultsPageSettingsCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public string $page,
        /** @var array<string, mixed> */
        public array $settings,
        public ?int $expectedVersion,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
