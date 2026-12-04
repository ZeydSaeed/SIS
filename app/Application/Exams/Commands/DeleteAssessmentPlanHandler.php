<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\DeleteAssessmentPlanResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class DeleteAssessmentPlanHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.DeleteAssessmentPlan';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): DeleteAssessmentPlanResult
    {
        assert($command instanceof DeleteAssessmentPlanCommand);

        return $this->runner->run(
            DeleteAssessmentPlanResult::class,
            self::COMMAND_NAME,
            'delete',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId],
            fn (): array => $this->editor->delete($command->planId, $command->schoolId),
        );
    }
}
