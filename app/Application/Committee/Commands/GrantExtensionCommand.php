<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «منح تمديد»: وقت إضافي لمعلم أو أكثر بعد إغلاق الموعد، مع السبب. */
final readonly class GrantExtensionCommand implements Command
{
    /**
     * @param  list<int>  $teacherIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public int $deadlineId,
        public array $teacherIds,
        public string $until,
        public string $reason,
        public ?string $idempotencyKey,
    ) {}
}
