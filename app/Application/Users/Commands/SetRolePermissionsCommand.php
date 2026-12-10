<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/** «صلاحيات الدور»: the role's permissions become exactly the ticked ones (plus the module bases they need). */
final readonly class SetRolePermissionsCommand implements Command
{
    /** @param  list<string>  $codes */
    public function __construct(
        public int $actorId,
        public int $roleId,
        public array $codes,
        public ?string $idempotencyKey,
    ) {}
}
