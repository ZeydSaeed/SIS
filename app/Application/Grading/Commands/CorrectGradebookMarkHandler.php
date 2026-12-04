<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\CorrectGradebookMarkResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Support\GradebookService;
use App\Domain\Grading\Exceptions\GradingException;

final class CorrectGradebookMarkHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.CorrectGradebookMark';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly GradebookService $gradebook,
        private readonly GradebookStorePort $store,
    ) {}

    public function handle(Command $command): CorrectGradebookMarkResult
    {
        assert($command instanceof CorrectGradebookMarkCommand);

        return CorrectGradebookMarkResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->sheetId, $command->enrollmentId, $command->itemId, $command->value, $command->reason],
            function () use ($command): array {
                $sheet = $this->store->lockSheetById($command->sheetId, $command->schoolId) ?? throw GradingException::notFound();
                $ctx = $this->gradebook->context($sheet->schoolId, $sheet->academicYearId, $sheet->sectionId, $sheet->subjectId, $sheet->itemId, $command->actorUserId);

                return $this->gradebook->correct($ctx, $sheet, $command->enrollmentId, $command->itemId, $command->value, $command->reason, $command->actorUserId);
            },
        ));
    }
}
