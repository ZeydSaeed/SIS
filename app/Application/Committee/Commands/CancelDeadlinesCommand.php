<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «إلغاء الموعد»: يبقى في السجل ولا يمنع الإدخال بعده. */
final readonly class CancelDeadlinesCommand implements Command
{
    /**
     * @param  list<int>  $deadlineIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $deadlineIds,
        public ?string $idempotencyKey,
    ) {}
}
