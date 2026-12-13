<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;

/**
 * Ends the codes whose time is over (daily schedule): past their validity date, holders who left (a graduated /
 * withdrawn student, a stopped teacher — for «until leaving»), ended duties, and students who moved on to a later
 * year when their category renews codes on promotion. `schoolId` null = every school.
 */
final readonly class ExpireIdCodesCommand implements Command
{
    public function __construct(
        public ?int $schoolId,
        public string $today,
        public string $idempotencyKey,
    ) {}
}
