<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** Add, rename or archive one of the school's own types («نوع المكوّن» = 1, «نوع التقويم» = 2). */
final readonly class SaveGradingItemTypeCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $category,
        public ?int $typeId,
        public string $name,
        public bool $archive,
        /** A built-in type (code < 100) renamed or hidden by the school; null for the school's own types. */
        public ?int $builtInCode,
        /** A new school type's chosen code (>= 100, free); null = the next free one. */
        public ?int $code = null,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
