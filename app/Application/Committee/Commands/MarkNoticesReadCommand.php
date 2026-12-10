<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** المعلم يقرأ تبليغاته. */
final readonly class MarkNoticesReadCommand implements Command
{
    /**
     * @param  list<int>  $noticeIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $noticeIds,
    ) {}
}
