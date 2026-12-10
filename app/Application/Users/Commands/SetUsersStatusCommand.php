<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/** «تفعيل» / «إيقاف» the selected accounts. */
final readonly class SetUsersStatusCommand implements Command
{
    /** @param  list<int>  $userIds */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $userIds,
        public int $status,
        public ?string $idempotencyKey,
    ) {}
}
