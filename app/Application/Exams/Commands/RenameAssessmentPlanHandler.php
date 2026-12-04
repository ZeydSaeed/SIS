<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\RenameAssessmentPlanResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class RenameAssessmentPlanHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.RenameAssessmentPlan';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): RenameAssessmentPlanResult
    {
        assert($command instanceof RenameAssessmentPlanCommand);

        return $this->runner->run(
            RenameAssessmentPlanResult::class,
            self::COMMAND_NAME,
            'rename',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId, 'name' => $command->name, 'type' => $command->schemeType],
            fn (): array => $this->editor->rename($command->planId, $command->schoolId, $command->name, $command->schemeType),
        );
    }
}
