<?php

namespace App\Application\IdCodes\Queries;

use App\Application\Contracts\Query;

/** A holder's codes, newest first («السجل»). */
final readonly class GetIdCodeHistoryQuery implements Query
{
    public function __construct(
        public int $schoolId,
        public int $kind,
        public int $holderId,
    ) {}
}
