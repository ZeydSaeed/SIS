<?php

namespace App\Application\Grading\Support;

use App\Application\Exams\Commands\AddAssessmentPlanItemsCommand;
use App\Application\Exams\Commands\AddAssessmentPlanItemsHandler;
use App\Application\Exams\Commands\CreateAssessmentPlanCommand;
use App\Application\Exams\Commands\CreateAssessmentPlanHandler;
use App\Application\Exams\Commands\SetAssessmentPlanSettingsCommand;
use App\Application\Exams\Commands\SetAssessmentPlanSettingsHandler;
use App\Application\Exams\Contracts\AssessmentPlanReadRepositoryInterface;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\SchemeTemplateStorePort;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;

/**
 * «قوالب المخططات» (owner's request, 2026-12-03): a template is a scheme's tree and settings saved by the school —
 * built in the scheme builder, then «حفظ كقالب» (new or over an existing template). A template has no year: terms
 * are kept by their order and matched to the year's terms when a scheme is created from it. Creating a scheme from
 * a template runs the scheme commands themselves (create, add items, settings), so every rule of a scheme applies.
 */
final class SchemeTemplateService
{
    public function __construct(
        private readonly SchemeTemplateStorePort $templates,
        private readonly GradingPlans $plans,
        private readonly AssessmentPlanReadRepositoryInterface $planReads,
        private readonly GradingAuthorityPort $authority,
    ) {}

    /** @return array<string, mixed> */
    public function saveFromPlan(int $schoolId, ?int $planId, ?int $templateId, string $name, ?string $description, int $actorUserId): array
    {
        $this->assertConfigure($actorUserId, $schoolId);
        [$name, $description] = self::texts($name, $description);
        if ($this->templates->nameTaken($schoolId, $name, $templateId)) {
            throw GradingException::templateNameTaken();
        }
        if ($templateId !== null && $this->templates->find($schoolId, $templateId) === null) {
            throw GradingException::notFound();
        }

        $tree = null;
        $settings = null;
        if ($planId !== null) {
            $plan = $this->plans->plan($planId, $schoolId) ?? throw GradingException::notFound();
            $termOrder = [];
            foreach ($this->planReads->terms($plan->academicYearId) as $term) {
                $termOrder[$term['id']] = $term['order'];
            }
            $tree = self::tree($this->plans->items($planId), $termOrder);
            if ($tree === []) {
                throw GradingException::invalidInput();
            }
            $settings = ['pass_score' => $plan->passScore, 'decimals' => $plan->decimals, 'max_failed_subjects' => $plan->maxFailedSubjects, 'decision_cap' => $plan->decisionCap];
        } elseif ($templateId === null) {
            throw GradingException::invalidInput();
        }

        if ($templateId === null) {
            $id = $this->templates->insert($schoolId, $name, $description, (array) $tree, (array) $settings, $planId, $actorUserId);

            return ['template_id' => $id, 'created' => true];
        }
        $this->templates->update($templateId, $name, $description, $tree, $settings, $planId, $actorUserId);

        return ['template_id' => $templateId, 'created' => false];
    }

    /** @param  list<int>  $ids */
    public function archive(int $schoolId, array $ids, int $actorUserId): array
    {
        $this->assertConfigure($actorUserId, $schoolId);

        return ['archived' => $this->templates->archive($schoolId, array_values(array_unique(array_map('intval', $ids))), $actorUserId)];
    }

    /** A new draft scheme from a saved template (its tree, then its settings). */
    public function createScheme(int $schoolId, int $academicYearId, int $templateId, string $code, string $name, int $actorUserId): array
    {
        $this->assertConfigure($actorUserId, $schoolId);
        $template = $this->templates->find($schoolId, $templateId) ?? throw GradingException::notFound();
        $terms = [];
        foreach ($this->planReads->terms($academicYearId) as $term) {
            $terms[$term['order']] = $term['id'];
        }
        $key = 'tpl-'.bin2hex(random_bytes(6));
        $planId = app(CreateAssessmentPlanHandler::class)->handle(new CreateAssessmentPlanCommand(
            $schoolId, $academicYearId, $code, $name, 'blank', null, 2, 1, $actorUserId, $key.'-create',
        ))->planId;

        $n = 0;
        $add = function (array $nodes, ?int $parentId) use (&$add, &$n, $schoolId, $planId, $terms, $actorUserId, $key): void {
            foreach ($nodes as $node) {
                $termOrder = $node['term_order'] ?? null;
                $itemIds = app(AddAssessmentPlanItemsHandler::class)->handle(new AddAssessmentPlanItemsCommand(
                    schoolId: $schoolId,
                    planId: $planId,
                    parentId: $parentId,
                    titles: [(string) $node['title']],
                    kind: (int) $node['kind'],
                    termId: $termOrder === null ? null : ($terms[(int) $termOrder] ?? null),
                    examTypeId: null,
                    deliveryMode: isset($node['delivery_mode']) ? (int) $node['delivery_mode'] : null,
                    aggregation: isset($node['aggregation']) ? (int) $node['aggregation'] : null,
                    maxScore: $node['max'] ?? null,
                    weight: $node['weight'] ?? null,
                    actorUserId: $actorUserId,
                    idempotencyKey: $key.'-item-'.(++$n),
                    titleEn: $node['title_en'] ?? null,
                    passScore: $node['pass'] ?? null,
                    isRequired: (bool) ($node['required'] ?? true),
                    componentType: isset($node['component_type']) ? (int) $node['component_type'] : null,
                ))->itemIds;
                $add((array) ($node['children'] ?? []), $itemIds[0] ?? null);
            }
        };
        $add($template['tree'], null);

        $s = $template['settings'];
        app(SetAssessmentPlanSettingsHandler::class)->handle(new SetAssessmentPlanSettingsCommand(
            $schoolId, $planId, $s['pass_score'] ?? null, (int) ($s['decimals'] ?? 2),
            isset($s['max_failed_subjects']) ? (int) $s['max_failed_subjects'] : null, $s['decision_cap'] ?? null, $actorUserId, $key.'-settings',
        ));

        return ['plan_id' => $planId, 'items' => $n];
    }

    /**
     * @param  list<PlanItemSnapshot>  $items
     * @param  array<int, int>  $termOrder  term id → order
     * @return list<array<string, mixed>>
     */
    private static function tree(array $items, array $termOrder): array
    {
        $children = GradingPlans::children($items);
        $build = function (int $parent) use (&$build, $children, $termOrder): array {
            $out = [];
            foreach ($children[$parent] ?? [] as $i) {
                $out[] = array_filter([
                    'kind' => $i->kind->value,
                    'title' => $i->title,
                    'title_en' => $i->titleEn,
                    'aggregation' => $i->aggregation?->value,
                    'delivery_mode' => $i->deliveryMode?->value,
                    'max' => $i->maxScore,
                    'weight' => $i->weight,
                    'pass' => $i->passScore,
                    'required' => $i->isRequired,
                    'component_type' => $i->componentType,
                    'term_order' => $i->termId === null ? null : ($termOrder[$i->termId] ?? null),
                    'children' => $build($i->id),
                ], static fn (mixed $v): bool => $v !== null && $v !== []);
            }

            return $out;
        };

        return $build(0);
    }

    /** @return array{0: string, 1: ?string} */
    private static function texts(string $name, ?string $description): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 150) {
            throw GradingException::invalidInput();
        }
        $description = $description === null ? null : trim($description);

        return [$name, $description === '' ? null : mb_substr((string) $description, 0, 500)];
    }

    private function assertConfigure(int $userId, int $schoolId): void
    {
        if (! $this->authority->allows($userId, $schoolId, GradingAbility::Configure)) {
            throw GradingException::forbidden();
        }
    }
}
