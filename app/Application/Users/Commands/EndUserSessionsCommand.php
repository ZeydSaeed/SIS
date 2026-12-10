<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/** «إنهاء الجلسات»: signs the selected accounts out on every device (they sign in again with their password). */
final readonly class EndUserSessionsCommand implements Command
{
    /** @param  list<int>  $userIds */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $userIds,
    ) {}
}
