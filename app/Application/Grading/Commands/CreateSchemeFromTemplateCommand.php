<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** A new draft scheme of a year from a saved template. */
final readonly class CreateSchemeFromTemplateCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $templateId,
        public string $code,
        public string $name,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
