<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\NewAssessmentPlanVersionResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class NewAssessmentPlanVersionHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.NewAssessmentPlanVersion';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): NewAssessmentPlanVersionResult
    {
        assert($command instanceof NewAssessmentPlanVersionCommand);

        return $this->runner->run(
            NewAssessmentPlanVersionResult::class,
            self::COMMAND_NAME,
            'new_version',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId],
            fn (): array => $this->editor->newVersion($command->planId, $command->schoolId, $command->actorUserId),
        );
    }
}
