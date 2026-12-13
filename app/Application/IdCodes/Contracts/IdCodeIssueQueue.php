<?php

namespace App\Application\IdCodes\Contracts;

use App\Application\IdCodes\Commands\IssueIdCodesCommand;

/** Hands a large issue to the queue (Constitution: bulk work never blocks the request). */
interface IdCodeIssueQueue
{
    public function dispatch(IssueIdCodesCommand $command): void;
}
