<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;

/** «إلغاء الرقم التعريفي» for the selected holders of one kind — no new code is given (at most 200). */
final readonly class RevokeIdCodesCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $kind,
        /** @var list<int> */
        public array $ids,
        public int $actorId,
        public string $idempotencyKey,
    ) {}
}
