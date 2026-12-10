<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/**
 * «الأقسام» of the selected accounts (PD-018, «رئيس القسم»): the departments of the school they are bound to — they then
 * see those departments only. No department = the whole school again.
 */
final readonly class SetUserDepartmentsCommand implements Command
{
    /**
     * @param  list<int>  $userIds
     * @param  list<int>  $departmentIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $userIds,
        public array $departmentIds,
        public ?string $idempotencyKey,
    ) {}
}
