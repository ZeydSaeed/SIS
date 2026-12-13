<?php

namespace App\Infrastructure\Jobs;

use App\Application\IdCodes\Commands\IssueIdCodesCommand;
use App\Application\IdCodes\Commands\IssueIdCodesHandler;
use App\Security\Context\SchoolContextScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** «توليد الأرقام التعريفية» for more holders than a request should wait for. Logs the count, never the codes. */
final class IssueIdCodesJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly IssueIdCodesCommand $command,
    ) {}

    public function handle(SchoolContextScope $scope, IssueIdCodesHandler $handler): void
    {
        $result = $scope->run($this->command->schoolId, fn () => $handler->handle($this->command));
        Log::info('idcodes.issued', [
            'school_id' => $this->command->schoolId,
            'kind' => $this->command->kind,
            'target' => $this->command->target,
            'issued' => $result->count,
            'errors' => $result->errors,
        ]);
    }
}
