<?php

namespace App\Infrastructure\IdCodes;

use App\Application\IdCodes\Commands\IssueIdCodesCommand;
use App\Application\IdCodes\Contracts\IdCodeIssueQueue;
use App\Infrastructure\Jobs\IssueIdCodesJob;

final class QueuedIdCodeIssue implements IdCodeIssueQueue
{
    public function dispatch(IssueIdCodesCommand $command): void
    {
        IssueIdCodesJob::dispatch($command)->afterCommit();
    }
}
