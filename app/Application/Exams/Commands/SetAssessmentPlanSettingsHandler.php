<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\SetAssessmentPlanSettingsResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class SetAssessmentPlanSettingsHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.SetAssessmentPlanSettings';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): SetAssessmentPlanSettingsResult
    {
        assert($command instanceof SetAssessmentPlanSettingsCommand);

        return $this->runner->run(
            SetAssessmentPlanSettingsResult::class,
            self::COMMAND_NAME,
            'settings',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            [
                'plan_id' => $command->planId,
                'pass_score' => $command->passScore,
                'decimals' => $command->decimals,
                'max_failed_subjects' => $command->maxFailedSubjects,
                'decision_cap' => $command->decisionCap,
            ],
            fn (): array => $this->editor->settings(
                $command->planId, $command->schoolId, $command->passScore, $command->decimals,
                $command->maxFailedSubjects, $command->decisionCap,
            ),
        );
    }
}
