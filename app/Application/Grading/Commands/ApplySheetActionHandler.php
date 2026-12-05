<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Grading\Results\ApplySheetActionResult;
use App\Domain\Grading\Exceptions\GradingException;

/**
 * Each sheet goes through the one-sheet step (its own transaction, rules, permission and log); a sheet that may not
 * take the step (another state, no right) is counted as refused and the others still go through.
 */
final class ApplySheetActionHandler implements CommandHandler
{
    public function __construct(private readonly TransitionGradebookSheetHandler $transition) {}

    public function handle(Command $command): ApplySheetActionResult
    {
        assert($command instanceof ApplySheetActionCommand);
        $done = [];
        $refused = [];
        foreach (array_values(array_unique($command->sheetIds)) as $sheetId) {
            try {
                $this->transition->handle(new TransitionGradebookSheetCommand(
                    schoolId: $command->schoolId,
                    sheetId: $sheetId,
                    action: 'move',
                    note: $command->note,
                    lockVersion: null,
                    actorUserId: $command->actorUserId,
                    idempotencyKey: $command->idempotencyKey.':'.$sheetId,
                    target: $command->target,
                ));
                $done[] = $sheetId;
            } catch (GradingException $e) {
                $refused[] = ['sheet_id' => $sheetId, 'code' => $e->errorCode()];
            }
        }

        return ApplySheetActionResult::fromPayload(['done' => $done, 'refused' => $refused]);
    }
}
