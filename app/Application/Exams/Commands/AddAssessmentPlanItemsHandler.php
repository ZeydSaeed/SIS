<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Results\AddAssessmentPlanItemsResult;
use App\Application\Exams\Support\AssessmentPlanCommandRunner;
use App\Application\Exams\Support\AssessmentPlanEditor;
use App\Domain\Exams\Services\AssessmentPlanRules;

final class AddAssessmentPlanItemsHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Exams.AddAssessmentPlanItems';

    public function __construct(
        private readonly AssessmentPlanCommandRunner $runner,
        private readonly AssessmentPlanEditor $editor,
    ) {}

    public function handle(Command $command): AddAssessmentPlanItemsResult
    {
        assert($command instanceof AddAssessmentPlanItemsCommand);

        return $this->runner->run(
            AddAssessmentPlanItemsResult::class,
            self::COMMAND_NAME,
            'add_items',
            $command->schoolId,
            $command->actorUserId,
            $command->idempotencyKey,
            $command->correlationId,
            ['plan_id' => $command->planId, 'parent_id' => $command->parentId, 'titles' => $command->titles, 'fields' => self::fieldsPayload($command)],
            fn (): array => $this->editor->addItems($command->planId, $command->schoolId, $command->parentId, AssessmentPlanRules::fields($command->kind, $command->titles[0] ?? '', $command->termId, $command->examTypeId, $command->deliveryMode, $command->aggregation, $command->maxScore, $command->weight, $command->titleEn, $command->passScore, $command->isRequired, $command->componentType, $command->function, $command->functionArg, $command->evaluationType, $command->functionParams, $command->sources, $command->isFinal, $command->abbreviation), $command->titles),
        );
    }

    /** @return array<string, mixed> */
    private static function fieldsPayload(AddAssessmentPlanItemsCommand $command): array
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
