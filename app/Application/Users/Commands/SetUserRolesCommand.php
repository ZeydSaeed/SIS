<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/**
 * «الأدوار» of the selected accounts in the school: the roles to give and the roles to end (an ended role is kept
 * with its end date — the history of who held what).
 */
final readonly class SetUserRolesCommand implements Command
{
    /**
     * @param  list<int>  $userIds
     * @param  list<int>  $addRoleIds
     * @param  list<int>  $removeRoleIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $userIds,
        public array $addRoleIds,
        public array $removeRoleIds,
        public ?string $idempotencyKey,
    ) {}
}
