<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** «التنسيق الشرطي»: the marks' colour rules of the school and year. */
final readonly class SaveGradingFormatCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        /** @var array{enabled: bool, rules: list<array{from: float|int, to: float|int, color: string, bold?: bool}>} */
        public array $format,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
