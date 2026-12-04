<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** Remove templates from the «البداية» list (archived, never deleted). */
final readonly class DeleteSchemeTemplatesCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public /** @var list<int> */
        array $ids,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
