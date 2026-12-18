<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\TransitionGradebookSheetResult;
use App\Application\Grading\Support\GradingCommandRunner;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Support\GradebookService;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\Services\GradebookWorkflow;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;
use App\Domain\Grading\ValueObjects\SheetAction;

final class TransitionGradebookSheetHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Grading.TransitionGradebookSheet';

    public function __construct(
        private readonly GradingCommandRunner $runner,
        private readonly GradebookService $gradebook,
        private readonly GradebookStorePort $store,
    ) {}

    public function handle(Command $command): TransitionGradebookSheetResult
    {
        assert($command instanceof TransitionGradebookSheetCommand);

        return TransitionGradebookSheetResult::fromPayload($this->runner->run(self::COMMAND_NAME, $command->schoolId, $command->actorUserId, $command->idempotencyKey,
            [$command->sheetId, $command->action, $command->note, $command->lockVersion, $command->target],
            function () use ($command): array {
                $target = $command->target === null ? null : (GradebookSheetStatus::tryFrom($command->target) ?? throw GradingException::invalidInput());
                $action = $target === null ? (SheetAction::fromName($command->action) ?? throw GradingException::invalidInput()) : null;
                $sheet = $this->store->lockSheetById($command->sheetId, $command->schoolId) ?? throw GradingException::notFound();
                // A chosen state: the step from the sheet's own state, read under its lock.
                $action ??= GradebookWorkflow::route($sheet->status, $target);
                $ctx = $this->gradebook->context($sheet->schoolId, $sheet->academicYearId, $sheet->sectionId, $sheet->subjectId, $sheet->itemId, $command->actorUserId);

                return $this->gradebook->transition($ctx, $sheet, $action, $command->note, $command->lockVersion, $command->actorUserId, $target, $command->asCommitteeChair);
            },
        ));
    }
}
