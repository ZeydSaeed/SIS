<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\ApplyDecisionMarksResult;
use App\Application\Grading\Support\DecisionMarksService;
use App\Application\Grading\Support\GradingCommandRunner;

final class ApplyDecisionMarksHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.ApplyDecisionMarks';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly DecisionMarksService $decisions,
    ) {}

    public function handle(Command $command): ApplyDecisionMarksResult
    {
        assert($command instanceof ApplyDecisionMarksCommand);

        return ApplyDecisionMarksResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->academicYearId, $command->sectionId, $command->budget, $command->priorities, $command->commit],
            fn (): array => $this->decisions->apply($command->schoolId, $command->academicYearId, $command->sectionId, $command->actorUserId, $command->budget, $command->priorities, $command->commit),
        ));
    }
}
