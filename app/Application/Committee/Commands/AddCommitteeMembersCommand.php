<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «إضافة أعضاء»: معلمو المدرسة بدور (رئيس، مقرر، عضو، مدقق). */
final readonly class AddCommitteeMembersCommand implements Command
{
    /**
     * @param  list<int>  $teacherIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public int $committeeId,
        public array $teacherIds,
        public int $role,
        public ?string $idempotencyKey,
    ) {}
}
