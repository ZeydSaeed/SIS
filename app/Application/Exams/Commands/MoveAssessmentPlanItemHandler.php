<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\MoveAssessmentPlanItemResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class MoveAssessmentPlanItemHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.MoveAssessmentPlanItem';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): MoveAssessmentPlanItemResult
    {
        assert($command instanceof MoveAssessmentPlanItemCommand);

        return $this->runner->run(
            MoveAssessmentPlanItemResult::class,
            self::COMMAND_NAME,
            'move_item',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId, 'item_id' => $command->itemId, 'parent_id' => $command->parentId, 'position' => $command->position],
            fn (): array => $this->editor->moveItem($command->planId, $command->schoolId, $command->itemId, $command->parentId, $command->position),
        );
    }
}
