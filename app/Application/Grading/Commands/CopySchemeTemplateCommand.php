<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** «نسخ القالب»: one or several copies of a saved template. */
final readonly class CopySchemeTemplateCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $templateId,
        public int $copies,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
