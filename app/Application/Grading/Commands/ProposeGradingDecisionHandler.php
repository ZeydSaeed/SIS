<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\ProposeGradingDecisionResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\DecisionService;

final class ProposeGradingDecisionHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.ProposeGradingDecision';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly DecisionService $decisions,
    ) {}

    public function handle(Command $command): ProposeGradingDecisionResult
    {
        assert($command instanceof ProposeGradingDecisionCommand);

        return ProposeGradingDecisionResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->kind, $command->input],
            fn (): array => $command->kind === DecisionService::EXEMPTIONS
                ? $this->decisions->proposeExemption($command->schoolId, $command->input, $command->actorUserId)
                : $this->decisions->proposeAdjustment($command->schoolId, $command->input, $command->actorUserId),
        ));
    }
}
