<?php

namespace App\Application\Grading\Support;

use App\Application\Exams\Commands\AddAssessmentPlanItemsCommand;
use App\Application\Exams\Commands\AddAssessmentPlanItemsHandler;
use App\Application\Exams\Commands\UpdateAssessmentPlanItemCommand;
use App\Application\Exams\Commands\UpdateAssessmentPlanItemHandler;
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
    public function saveFromPlan(int $schoolId, ?int $planId, ?int $templateId, string $name, ?string $description, int $actorUserId, ?array $editedTree = null, ?array $editedSettings = null): array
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
            $settings = ['pass_score' => $plan->passScore, 'decimals' => $plan->decimals, 'max_failed_subjects' => $plan->maxFailedSubjects, 'decision_cap' => $plan->decisionCap, 'scheme_type' => $plan->schemeType];
        } elseif ($editedTree !== null && $templateId !== null) {
            // «تحرير القالب»: every node is checked by the scheme rules themselves before it is stored.
            $tree = self::checkedTree($editedTree);
            $settings = self::checkedSettings($editedSettings ?? []);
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

    /**
     * «نسخ القالب»: one or several copies of a template («الاسم (نسخة n)»), each a template of its own.
     *
     * @return array<string, mixed>
     */
    public function copy(int $schoolId, int $templateId, int $copies, int $actorUserId): array
    {
        $this->assertConfigure($actorUserId, $schoolId);
        if ($copies < 1 || $copies > 20) {
            throw GradingException::invalidInput();
        }
        $template = $this->templates->find($schoolId, $templateId) ?? throw GradingException::notFound();
        $ids = [];
        $n = 0;
        while (count($ids) < $copies) {
            $n++;
            $name = mb_substr($template['name'], 0, 130).' (نسخة '.$n.')';
            if ($n > 200) {
                throw GradingException::templateNameTaken();
            }
            if ($this->templates->nameTaken($schoolId, $name, null)) {
                continue;
            }
            $ids[] = $this->templates->insert($schoolId, $name, $template['description'], $template['tree'], $template['settings'], null, $actorUserId);
        }

        return ['template_ids' => $ids];
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @return list<array<string, mixed>>
     */
    private static function checkedTree(array $nodes, int $parentKind = 0, int &$count = 0): array
    {
        $allowed = [0 => [1, 2], 1 => [1, 2], 2 => [3], 3 => [4], 4 => []];
        $out = [];
        foreach (array_values($nodes) as $node) {
            if (! is_array($node) || ++$count > 300) {
                throw GradingException::invalidInput();
            }
            $kind = (int) ($node['kind'] ?? 0);
            if (! in_array($kind, $allowed[$parentKind] ?? [], true)) {
                throw GradingException::invalidInput();
            }
            $f = \App\Domain\Exams\Services\AssessmentPlanRules::fields(
                $kind, (string) ($node['title'] ?? ''), null, null,
                isset($node['delivery_mode']) ? (int) $node['delivery_mode'] : null,
                isset($node['aggregation']) ? (int) $node['aggregation'] : null,
                isset($node['max']) ? (string) $node['max'] : null,
                isset($node['weight']) ? (string) $node['weight'] : null,
                isset($node['title_en']) ? (string) $node['title_en'] : null,
                isset($node['pass']) ? (string) $node['pass'] : null,
                (bool) ($node['required'] ?? true),
                isset($node['component_type']) ? (int) $node['component_type'] : null,
                isset($node['function']) ? (string) $node['function'] : null,
                isset($node['function_arg']) ? (string) $node['function_arg'] : null,
                isset($node['evaluation_type']) ? (int) $node['evaluation_type'] : null,
                isset($node['function_params']) && is_array($node['function_params']) ? $node['function_params'] : null,
                null,
                (bool) ($node['final'] ?? false),
                isset($node['abbreviation']) ? (string) $node['abbreviation'] : null,
            );
            $computed = $kind === 1 && $f->aggregation !== null;
            $termOrder = isset($node['term_order']) && $kind <= 2 ? (int) $node['term_order'] : null;
            if ($termOrder !== null && ($termOrder < 1 || $termOrder > 20)) {
                throw GradingException::invalidInput();
            }
            $out[] = array_filter([
                'kind' => $kind,
                'title' => $f->title,
                'title_en' => $f->titleEn,
                'aggregation' => $f->aggregation?->value,
                'delivery_mode' => $f->deliveryMode?->value,
                'max' => $f->maxScore,
                'weight' => $f->weight,
                'pass' => $f->passScore,
                'required' => $f->isRequired,
                'component_type' => $f->componentType,
                'function' => $f->function?->value,
                'function_arg' => $f->functionArg,
                'evaluation_type' => $f->evaluationType,
                'function_params' => $f->functionParams,
                'ref' => isset($node['ref']) ? (string) $node['ref'] : null,
                'abbreviation' => $f->abbreviation,
                'sources' => $computed && is_array($node['sources'] ?? null) && $node['sources'] !== [] ? array_values(array_map('strval', $node['sources'])) : null,
                'final' => $f->isFinal ? true : null,
                'term_order' => $termOrder,
                'children' => self::checkedTree((array) ($node['children'] ?? []), $kind, $count),
            ], static fn (mixed $v): bool => $v !== null && $v !== []);
        }
        if ($parentKind === 0 && $out === []) {
            throw GradingException::invalidInput();
        }
        if ($parentKind === 0) {
            self::assertTemplateRefs($out);
        }

        return $out;
    }

    /**
     * Every «يُحسب من» of an edited template names another node of it that has a mark; one final node at most.
     *
     * @param  list<array<string, mixed>>  $tree
     */
    private static function assertTemplateRefs(array $tree): void
    {
        $nodes = [];
        $walk = static function (array $list) use (&$walk, &$nodes): void {
            foreach ($list as $n) {
                $nodes[] = $n;
                $walk((array) ($n['children'] ?? []));
            }
        };
        $walk($tree);
        $marked = [];
        foreach ($nodes as $n) {
            if (isset($n['ref']) && ! ((int) $n['kind'] === 1 && ! isset($n['aggregation']))) {
                $marked[(string) $n['ref']] = true;
            }
        }
        $finals = 0;
        foreach ($nodes as $n) {
            foreach ((array) ($n['sources'] ?? []) as $ref) {
                if (! isset($marked[(string) $ref]) || (string) $ref === (string) ($n['ref'] ?? '')) {
                    throw GradingException::invalidInput();
                }
            }
            $finals += ($n['final'] ?? false) ? 1 : 0;
        }
        if ($finals > 1) {
            throw GradingException::invalidInput();
        }
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private static function checkedSettings(array $s): array
    {
        [$pass, $decimals, $failed, $cap] = \App\Domain\Exams\Services\AssessmentPlanRules::settings(
            isset($s['pass_score']) && $s['pass_score'] !== '' ? (string) $s['pass_score'] : null,
            (int) ($s['decimals'] ?? 2),
            isset($s['max_failed_subjects']) && $s['max_failed_subjects'] !== '' ? (int) $s['max_failed_subjects'] : null,
            isset($s['decision_cap']) && $s['decision_cap'] !== '' ? (string) $s['decision_cap'] : null,
        );
        $type = isset($s['scheme_type']) ? trim((string) $s['scheme_type']) : '';

        return ['pass_score' => $pass, 'decimals' => $decimals, 'max_failed_subjects' => $failed, 'decision_cap' => $cap, 'scheme_type' => $type === '' ? null : mb_substr($type, 0, 100)];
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
        $refs = [];
        $links = [];
        $add = function (array $nodes, ?int $parentId) use (&$add, &$n, &$refs, &$links, $schoolId, $planId, $terms, $actorUserId, $key): void {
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
                    function: isset($node['function']) ? (string) $node['function'] : null,
                    functionArg: $node['function_arg'] ?? null,
                    evaluationType: isset($node['evaluation_type']) ? (int) $node['evaluation_type'] : null,
                    functionParams: isset($node['function_params']) ? (array) $node['function_params'] : null,
                    abbreviation: isset($node['abbreviation']) ? (string) $node['abbreviation'] : null,
                ))->itemIds;
                if (isset($node['ref'])) {
                    $refs[(string) $node['ref']] = $itemIds[0] ?? null;
                }
                if (($node['sources'] ?? []) !== [] || ($node['final'] ?? false)) {
                    $links[] = [$itemIds[0] ?? null, $node];
                }
                $add((array) ($node['children'] ?? []), $itemIds[0] ?? null);
            }
        };
        $add($template['tree'], null);
        // «يُحسب من» and «الدرجة النهائية» once every item exists (through the scheme command and its rules).
        foreach ($links as [$itemId, $node]) {
            if ($itemId === null) {
                continue;
            }
            $termOrder = $node['term_order'] ?? null;
            app(UpdateAssessmentPlanItemHandler::class)->handle(new UpdateAssessmentPlanItemCommand(
                schoolId: $schoolId,
                planId: $planId,
                itemId: $itemId,
                title: (string) $node['title'],
                kind: (int) $node['kind'],
                termId: $termOrder === null ? null : ($terms[(int) $termOrder] ?? null),
                examTypeId: null,
                deliveryMode: isset($node['delivery_mode']) ? (int) $node['delivery_mode'] : null,
                aggregation: isset($node['aggregation']) ? (int) $node['aggregation'] : null,
                maxScore: $node['max'] ?? null,
                weight: $node['weight'] ?? null,
                actorUserId: $actorUserId,
                idempotencyKey: $key.'-link-'.$itemId,
                titleEn: $node['title_en'] ?? null,
                passScore: $node['pass'] ?? null,
                isRequired: (bool) ($node['required'] ?? true),
                componentType: isset($node['component_type']) ? (int) $node['component_type'] : null,
                function: isset($node['function']) ? (string) $node['function'] : null,
                functionArg: $node['function_arg'] ?? null,
                evaluationType: isset($node['evaluation_type']) ? (int) $node['evaluation_type'] : null,
                functionParams: isset($node['function_params']) ? (array) $node['function_params'] : null,
                abbreviation: isset($node['abbreviation']) ? (string) $node['abbreviation'] : null,
                sources: array_values(array_filter(array_map(static fn (mixed $ref): ?int => $refs[(string) $ref] ?? null, (array) ($node['sources'] ?? [])))) ?: null,
                isFinal: (bool) ($node['final'] ?? false),
            ));
        }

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
                    'function' => $i->function?->value,
                    'function_arg' => $i->functionArg,
                    'evaluation_type' => $i->evaluationType,
                    'function_params' => $i->functionParams,
                    'ref' => $i->id,
                    'abbreviation' => $i->abbreviation,
                    'sources' => $i->sources,
                    'final' => $i->isFinal ? true : null,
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
