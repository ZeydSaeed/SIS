<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\ActivateAssessmentPlanResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class ActivateAssessmentPlanHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.ActivateAssessmentPlan';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): ActivateAssessmentPlanResult
    {
        assert($command instanceof ActivateAssessmentPlanCommand);

        return $this->runner->run(
            ActivateAssessmentPlanResult::class,
            self::COMMAND_NAME,
            'activate',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId],
            fn (): array => $this->editor->activate($command->planId, $command->schoolId),
        );
    }
}
