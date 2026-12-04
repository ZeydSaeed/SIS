<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\SaveGradebookMarksResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Support\GradebookService;

final class SaveGradebookMarksHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.SaveGradebookMarks';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly GradebookService $gradebook,
    ) {}

    public function handle(Command $command): SaveGradebookMarksResult
    {
        assert($command instanceof SaveGradebookMarksCommand);

        return SaveGradebookMarksResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->academicYearId, $command->sectionId, $command->subjectId, $command->itemId, $command->rows, $command->lockVersion],
            fn (): array => $this->gradebook->save(
                $this->gradebook->context($command->schoolId, $command->academicYearId, $command->sectionId, $command->subjectId, $command->itemId, $command->actorUserId),
                $command->rows,
                $command->lockVersion,
                $command->actorUserId,
            ),
        ));
    }
}
