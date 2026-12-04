<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\RemoveAssessmentPlanItemResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class RemoveAssessmentPlanItemHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.RemoveAssessmentPlanItem';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): RemoveAssessmentPlanItemResult
    {
        assert($command instanceof RemoveAssessmentPlanItemCommand);

        return $this->runner->run(
            RemoveAssessmentPlanItemResult::class,
            self::COMMAND_NAME,
            'remove_item',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId, 'item_id' => $command->itemId],
            fn (): array => $this->editor->removeItem($command->planId, $command->schoolId, $command->itemId),
        );
    }
}
