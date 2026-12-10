<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/** «إيقاف الدور» / «تفعيل الدور»: a stopped role gives nothing until it is active again (it is never deleted). */
final readonly class SetRolesStatusCommand implements Command
{
    /** @param  list<int>  $roleIds */
    public function __construct(
        public int $actorId,
        public array $roleIds,
        public bool $active,
        public ?string $idempotencyKey,
    ) {}
}
