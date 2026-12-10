<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «سحب التمديد» (يبقى في السجل). */
final readonly class RevokeExtensionsCommand implements Command
{
    /**
     * @param  list<int>  $extensionIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $extensionIds,
        public ?string $idempotencyKey,
    ) {}
}
