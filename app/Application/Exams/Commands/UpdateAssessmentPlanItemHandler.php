<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\UpdateAssessmentPlanItemResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;
use App\Domain\Exams\Services\AssessmentPlanRules;

final class UpdateAssessmentPlanItemHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.UpdateAssessmentPlanItem';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): UpdateAssessmentPlanItemResult
    {
        assert($command instanceof UpdateAssessmentPlanItemCommand);

        return $this->runner->run(
            UpdateAssessmentPlanItemResult::class,
            self::COMMAND_NAME,
            'update_item',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId, 'item_id' => $command->itemId, 'title' => $command->title, 'fields' => self::fieldsPayload($command)],
            fn (): array => $this->editor->updateItem($command->planId, $command->schoolId, $command->itemId, AssessmentPlanRules::fields($command->kind, $command->title, $command->termId, $command->examTypeId, $command->deliveryMode, $command->aggregation, $command->maxScore, $command->weight, $command->titleEn, $command->passScore, $command->isRequired, $command->componentType, $command->function, $command->functionArg, $command->evaluationType, $command->functionParams, $command->sources, $command->isFinal, $command->abbreviation)),
        );
    }

    /** @return array<string, mixed> */
    private static function fieldsPayload(UpdateAssessmentPlanItemCommand $command): array
    {
        return [
            'kind' => $command->kind,
            'term_id' => $command->termId,
            'exam_type_id' => $command->examTypeId,
            'delivery_mode' => $command->deliveryMode,
            'aggregation' => $command->aggregation,
            'max_score' => $command->maxScore,
            'weight' => $command->weight,
            'title_en' => $command->titleEn,
            'pass_score' => $command->passScore,
            'is_required' => $command->isRequired,
            'component_type' => $command->componentType,
            'function_code' => $command->function,
            'function_arg' => $command->functionArg,
            'evaluation_type' => $command->evaluationType,
            'function_params' => $command->functionParams,
            'sources' => $command->sources,
            'is_final' => $command->isFinal,
            'abbreviation' => $command->abbreviation,
        ];
    }
}
