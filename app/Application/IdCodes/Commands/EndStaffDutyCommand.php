<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;

/** «إنهاء الواجب»: the duty ends on `effectiveTo` (kept as history); its code ends with it. */
final readonly class EndStaffDutyCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $dutyId,
        public string $effectiveTo,
        public int $actorId,
        public string $idempotencyKey,
    ) {}
}
