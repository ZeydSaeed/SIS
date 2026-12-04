<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\RetireAssessmentPlanResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class RetireAssessmentPlanHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.RetireAssessmentPlan';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): RetireAssessmentPlanResult
    {
        assert($command instanceof RetireAssessmentPlanCommand);

        return $this->runner->run(
            RetireAssessmentPlanResult::class,
            self::COMMAND_NAME,
            'retire',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId],
            fn (): array => $this->editor->retire($command->planId, $command->schoolId),
        );
    }
}
