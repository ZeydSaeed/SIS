<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\CommitSubjectResultsResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Support\ResultsService;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;

final class CommitSubjectResultsHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.CommitSubjectResults';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly ResultsService $results,
        private readonly GradingAuthorityPort $authority,
    ) {}

    public function handle(Command $command): CommitSubjectResultsResult
    {
        assert($command instanceof CommitSubjectResultsCommand);

        if (! $this->authority->allows($command->actorUserId, $command->schoolId, GradingAbility::Calculate)) {
            throw GradingException::forbidden();
        }

        return CommitSubjectResultsResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->academicYearId, $command->sectionId, $command->subjectId],
            fn (): array => $this->results->commit($command->schoolId, $command->academicYearId, $command->sectionId, $command->subjectId, $command->actorUserId),
        ));
    }
}
