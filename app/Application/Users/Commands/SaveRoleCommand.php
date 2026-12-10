<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/** «دور جديد» / «تعديل الدور»: its name and description; a new role may start from another role's permissions. */
final readonly class SaveRoleCommand implements Command
{
    public function __construct(
        public int $actorId,
        public ?int $roleId,
        public string $name,
        public ?string $description,
        public ?int $copyFromRoleId,
        public ?string $idempotencyKey,
    ) {}
}
