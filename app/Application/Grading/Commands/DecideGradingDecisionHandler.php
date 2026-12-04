<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\DecideGradingDecisionResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\DecisionService;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\DecisionStatus;

final class DecideGradingDecisionHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.DecideGradingDecision';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly DecisionService $decisions,
    ) {}

    public function handle(Command $command): DecideGradingDecisionResult
    {
        assert($command instanceof DecideGradingDecisionCommand);

        $table = $command->kind === DecisionService::EXEMPTIONS ? DecisionService::EXEMPTIONS : DecisionService::ADJUSTMENTS;
        $status = DecisionStatus::tryFrom($command->status) ?? throw GradingException::invalidInput();

        return DecideGradingDecisionResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$table, $command->id, $command->status, $command->note],
            fn (): array => $this->decisions->decide($table, $command->schoolId, $command->id, $status, $command->note, $command->actorUserId),
        ));
    }
}
