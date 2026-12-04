<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\CreateAssessmentPlanResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;

final class CreateAssessmentPlanHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.CreateAssessmentPlan';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): CreateAssessmentPlanResult
    {
        assert($command instanceof CreateAssessmentPlanCommand);

        return $this->runner->run(
            CreateAssessmentPlanResult::class,
            self::COMMAND_NAME,
            'create',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['academic_year_id' => $command->academicYearId, 'code' => $command->code, 'name' => $command->name, 'source' => $command->source, 'copy_from' => $command->copyFromPlanId, 'months' => $command->monthsPerTerm, 'delivery' => $command->deliveryMode],
            fn (): array => $this->editor->create($command->schoolId, $command->academicYearId, $command->code, $command->name, $command->source, $command->copyFromPlanId, $command->monthsPerTerm, $command->deliveryMode, $command->actorUserId),
        );
    }
}
