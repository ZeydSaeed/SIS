<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\GradingJobDispatcher;
use App\Application\Grading\Contracts\GradingStatusStore;
use App\Application\Grading\Results\QueueYearCalculationResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;

final class QueueYearCalculationHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.QueueYearCalculation';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly GradingAuthorityPort $authority,
        private readonly GradingJobDispatcher $jobs,
        private readonly GradingStatusStore $status,
    ) {}

    public function handle(Command $command): QueueYearCalculationResult
    {
        assert($command instanceof QueueYearCalculationCommand);
        if (! $this->authority->allows($command->actorUserId, $command->schoolId, GradingAbility::Calculate)) {
            throw GradingException::forbidden();
        }

        return QueueYearCalculationResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->academicYearId],
            function () use ($command): array {
                $this->status->putYearCalculation($command->schoolId, $command->academicYearId, ['status' => 'queued', 'queued_at' => now()->toIso8601String()]);
                $this->jobs->calculateYear($command->schoolId, $command->academicYearId, $command->actorUserId);

                return ['queued' => true];
            },
        ));
    }
}
