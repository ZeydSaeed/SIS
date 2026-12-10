<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «تبليغ المدرسين»: نص التبليغ ونوعه، للمعلمين المحددين أو لكل معلمي السنة. */
final readonly class SendNoticeCommand implements Command
{
    /**
     * @param  list<int>|null  $teacherIds
     */
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $actorId,
        public ?int $committeeId,
        public ?int $deadlineId,
        public int $kind,
        public string $title,
        public string $body,
        public ?array $teacherIds,
        public ?string $idempotencyKey,
    ) {}
}
