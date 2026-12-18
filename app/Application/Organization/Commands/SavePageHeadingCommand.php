<?php

namespace App\Application\Organization\Commands;

use App\Application\Contracts\Command;

/** «ترويسة الصفحات»: replace the school's one page heading (every page shows it). */
final readonly class SavePageHeadingCommand implements Command
{
    public function __construct(
        public int $schoolId,
        /** @var array<string, mixed> */
        public array $template,
        public int $actorUserId,
        public ?string $idempotencyKey,
    ) {}
}
