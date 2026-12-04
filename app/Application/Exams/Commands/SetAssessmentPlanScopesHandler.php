<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\SetAssessmentPlanScopesResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;
use App\Domain\Exams\Data\PlanScope;

final class SetAssessmentPlanScopesHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.SetAssessmentPlanScopes';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): SetAssessmentPlanScopesResult
    {
        assert($command instanceof SetAssessmentPlanScopesCommand);

        return $this->runner->run(
            SetAssessmentPlanScopesResult::class,
            self::COMMAND_NAME,
            'set_scopes',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId, 'scopes' => array_map(static fn (PlanScope $s): string => $s->key(), $command->scopes)],
            fn (): array => $this->editor->setScopes($command->planId, $command->schoolId, $command->scopes),
        );
    }
}
