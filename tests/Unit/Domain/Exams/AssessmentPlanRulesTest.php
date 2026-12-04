<?php

namespace Tests\Unit\Domain\Exams;

use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Data\PlanPlace;
use App\Domain\Exams\Data\PlanScope;
use App\Domain\Exams\Data\PlanTemplateNode;
use App\Domain\Exams\Data\PlanTreeIssue;
use App\Domain\Exams\Exceptions\AssessmentPlanException;
use App\Domain\Exams\Services\AssessmentPlanRules;
use App\Domain\Exams\Services\IraqiVocationalPlanTemplate;
use App\Domain\Exams\Services\PlanScopeResolver;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Assessment plans (DEC-062..065): item fields, tree levels, activation issues, scope resolution, the default template. */
final class AssessmentPlanRulesTest extends TestCase
{
    private static function item(int $id, ?int $parent, PlanItemKind $kind, array $o = []): PlanItemSnapshot
    {
        return new PlanItemSnapshot(
            id: $id,
            planId: 1,
            parentId: $parent,
            kind: $kind,
            title: $o['title'] ?? 'i'.$id,
            termId: $o['term'] ?? null,
            examTypeId: $o['type'] ?? null,
            deliveryMode: $kind === PlanItemKind::Exam ? DeliveryMode::Theory : null,
            aggregation: $o['agg'] ?? ($kind === PlanItemKind::Group ? PlanAggregation::Mean : null),
            maxScore: $o['max'] ?? ($kind === PlanItemKind::Group ? null : '100.00'),
            weight: $o['weight'] ?? null,
            sortOrder: $o['sort'] ?? $id,
        );
    }

    /** @param  list<PlanTreeIssue>  $issues */
    private static function codes(array $issues): array
    {
        return array_map(static fn ($i): string => $i->code, $issues);
    }

    #[Test]
    public function fields_are_normalized_per_kind(): void
    {
        $exam = AssessmentPlanRules::fields(2, '  الشهر الأول ', 5, 7, 2, 3, '100', '12.5');
        $this->assertSame('الشهر الأول', $exam->title);
        $this->assertSame('100.00', $exam->maxScore);
        $this->assertSame('12.50', $exam->weight);
        $this->assertNull($exam->aggregation, 'an exam does not aggregate');
        $this->assertSame(DeliveryMode::Practical, $exam->deliveryMode);

        $part = AssessmentPlanRules::fields(4, 'القياس', 5, 7, 2, 1, '10', null);
        $this->assertNull($part->termId);
        $this->assertNull($part->examTypeId);
        $this->assertNull($part->deliveryMode);

        $group = AssessmentPlanRules::fields(1, 'الفصل الأول', 5, 7, 2, 1, '100', null);
        $this->assertNull($group->maxScore);
        $this->assertNull($group->examTypeId);
        $this->assertSame(PlanAggregation::Mean, $group->aggregation);
    }

    #[Test]
    public function invalid_fields_are_refused_with_stable_codes(): void
    {
        $cases = [
            'exams.plans.kind_invalid' => fn () => AssessmentPlanRules::fields(9, 'x', null, null, 1, null, '10', null),
            'exams.plans.title_invalid' => fn () => AssessmentPlanRules::fields(2, '  ', null, null, 1, null, '10', null),
            'exams.plans.score_required' => fn () => AssessmentPlanRules::fields(3, 'x', null, null, null, null, null, null),
            'exams.plans.score_invalid' => fn () => AssessmentPlanRules::fields(3, 'x', null, null, null, null, '1000.01', null),
            'exams.plans.weight_invalid' => fn () => AssessmentPlanRules::fields(3, 'x', null, null, null, null, '10', '100.5'),
            'exams.plans.delivery_required' => fn () => AssessmentPlanRules::fields(2, 'x', null, null, null, null, '10', null),
            'exams.plans.aggregation_required' => fn () => AssessmentPlanRules::fields(1, 'x', null, null, null, 9, null, null),
        ];
        foreach ($cases as $code => $case) {
            try {
                $case();
                $this->fail("expected {$code}");
            } catch (AssessmentPlanException $e) {
                $this->assertSame($code, $e->errorCode());
            }
        }
        $this->assertSame('0.50', AssessmentPlanRules::score('0.5'));
    }

    #[Test]
    public function levels_go_group_exam_exercise_part(): void
    {
        $group = self::item(1, null, PlanItemKind::Group);
        $exam = self::item(2, 1, PlanItemKind::Exam);
        $exercise = self::item(3, 2, PlanItemKind::Exercise);

        AssessmentPlanRules::assertParent(null, PlanItemKind::Group);
        AssessmentPlanRules::assertParent(null, PlanItemKind::Exam);
        AssessmentPlanRules::assertParent($group, PlanItemKind::Group);
        AssessmentPlanRules::assertParent($exam, PlanItemKind::Exercise);
        AssessmentPlanRules::assertParent($exercise, PlanItemKind::Part);

        foreach ([[null, PlanItemKind::Part], [$group, PlanItemKind::Exercise], [$exam, PlanItemKind::Exam], [$exercise, PlanItemKind::Exercise]] as [$parent, $kind]) {
            try {
                AssessmentPlanRules::assertParent($parent, $kind);
                $this->fail('expected parent_invalid');
            } catch (AssessmentPlanException $e) {
                $this->assertSame('exams.plans.parent_invalid', $e->errorCode());
            }
        }
    }

    #[Test]
    public function an_item_cannot_move_inside_itself_and_a_subtree_lists_children_first(): void
    {
        $items = [
            self::item(1, null, PlanItemKind::Group),
            self::item(2, 1, PlanItemKind::Group),
            self::item(3, 2, PlanItemKind::Exam),
            self::item(4, null, PlanItemKind::Group),
        ];
        AssessmentPlanRules::assertMove($items, 2, 4);
        AssessmentPlanRules::assertMove($items, 2, null);

        $this->expectExceptionObject(AssessmentPlanException::cycle());
        try {
            AssessmentPlanRules::assertMove($items, 1, 2);
        } finally {
            $this->assertSame([3, 2, 1], AssessmentPlanRules::subtree($items, 1));
        }
    }

    #[Test]
    public function a_complete_plan_has_no_issues(): void
    {
        $items = [
            self::item(1, null, PlanItemKind::Group, ['agg' => PlanAggregation::Weighted]),
            self::item(2, 1, PlanItemKind::Group, ['weight' => '50', 'term' => 10]),
            self::item(3, 2, PlanItemKind::Exam, ['type' => 1]),
            self::item(4, 1, PlanItemKind::Exam, ['weight' => '50.00', 'term' => 11, 'type' => 2]),
            self::item(5, 4, PlanItemKind::Exercise, ['max' => '60.00']),
            self::item(6, 4, PlanItemKind::Exercise, ['max' => '40.00']),
            self::item(7, 6, PlanItemKind::Part, ['max' => '15.50']),
            self::item(8, 6, PlanItemKind::Part, ['max' => '24.50']),
        ];
        $this->assertSame([], AssessmentPlanRules::treeIssues($items, 1));
        $this->assertSame(10, AssessmentPlanRules::termOf($items[2], AssessmentPlanRules::index($items)), 'an exam takes the term of its group');
    }

    #[Test]
    public function every_gap_is_reported(): void
    {
        $items = [
            self::item(1, null, PlanItemKind::Group, ['agg' => PlanAggregation::Weighted]),
            self::item(2, 1, PlanItemKind::Exam, ['weight' => '60', 'term' => 10]),            // no mark type: allowed (ADR-026)
            self::item(3, 1, PlanItemKind::Exam, ['weight' => '30', 'type' => 1]),             // no term: allowed; weights 90
            self::item(4, null, PlanItemKind::Group),                                          // empty group
            self::item(5, null, PlanItemKind::Exam, ['term' => 10, 'type' => 2, 'max' => '20.00']),
            self::item(6, 5, PlanItemKind::Exercise, ['max' => '10.00']),                      // exercises 10 ≠ 20
            self::item(7, 6, PlanItemKind::Part, ['max' => '4.00']),                           // parts 4 ≠ 10
            self::item(8, null, PlanItemKind::Exam, ['term' => 10, 'type' => 2]),              // same term + type as 5
        ];
        $codes = self::codes(AssessmentPlanRules::treeIssues($items, 0));
        sort($codes);
        $this->assertSame([
            'exams.plans.issue.exercises_sum',
            'exams.plans.issue.group_empty',
            'exams.plans.issue.no_scope',
            'exams.plans.issue.parts_sum',
            'exams.plans.issue.slot_duplicate',
            'exams.plans.issue.weights_sum',
        ], $codes);
        $this->assertSame(['exams.plans.issue.no_scope', 'exams.plans.issue.no_exam'], self::codes(AssessmentPlanRules::treeIssues([], 0)));
    }

    #[Test]
    public function the_most_specific_scope_wins(): void
    {
        $school = new PlanScope;
        $branch = new PlanScope(branchId: 1);
        $department = new PlanScope(branchId: 1, departmentId: 2);
        $section = new PlanScope(sectionId: 5);
        $subject = new PlanScope(subjectId: 9);
        $candidates = [
            ['planId' => 10, 'scope' => $school],
            ['planId' => 11, 'scope' => $branch],
            ['planId' => 12, 'scope' => $department],
            ['planId' => 13, 'scope' => $section],
            ['planId' => 14, 'scope' => $subject],
        ];

        $this->assertSame(10, PlanScopeResolver::resolve($candidates, new PlanPlace(7, 8, 3, 6, 1)));
        $this->assertSame(11, PlanScopeResolver::resolve($candidates, new PlanPlace(1, 8, 3, 6, 1)));
        $this->assertSame(12, PlanScopeResolver::resolve($candidates, new PlanPlace(1, 2, 3, 6, 1)));
        $this->assertSame(13, PlanScopeResolver::resolve($candidates, new PlanPlace(1, 2, 3, 5, 1)));
        $this->assertSame(14, PlanScopeResolver::resolve($candidates, new PlanPlace(1, 2, 3, 5, 9)));
        $this->assertNull(PlanScopeResolver::resolve([['planId' => 11, 'scope' => $branch]], new PlanPlace(4, null, null, null, null)));

        $this->assertTrue(PlanScopeResolver::conflicts([$department], [$school, new PlanScope(branchId: 1, departmentId: 2)]));
        $this->assertFalse(PlanScopeResolver::conflicts([$department], [$school, $branch]));

        $this->expectExceptionObject(AssessmentPlanException::scopeConflict());
        PlanScopeResolver::resolve([['planId' => 1, 'scope' => $branch], ['planId' => 2, 'scope' => new PlanScope(branchId: 1)]], new PlanPlace(1, null, null, null, null));
    }

    #[Test]
    public function the_iraqi_template_follows_the_ministry_shape(): void
    {
        [$term1, $mid, $term2, $coursework, $final, $result] = IraqiVocationalPlanTemplate::build(3, DeliveryMode::Practical);
        $this->assertNull($term1->aggregation, 'a term is a heading');
        $this->assertSame([1, 1, 2], [$term1->termOrder, $mid->termOrder, $term2->termOrder]);
        $this->assertSame('MID', $mid->examTypeCode);
        $this->assertSame(['M1', 'M2', 'M3', null], array_map(static fn (PlanTemplateNode $n): ?string => $n->examTypeCode, $term2->children));
        $this->assertSame(['t2m1', 't2m2', 't2m3'], $term2->children[3]->sources, 'معدل الفصل الثاني = متوسط أشهره');
        $this->assertSame(DeliveryMode::Practical, $term2->children[0]->deliveryMode);
        $this->assertSame('امتحان الشهر الثالث', $term1->children[2]->title);
        $this->assertSame(['t1', 'mid', 't2'], $coursework->sources);
        $this->assertSame('FIN', $final->examTypeCode);
        $this->assertSame(2, $final->termOrder);
        $this->assertSame(['cw', 'fin'], $result->sources);
        $this->assertTrue($result->isFinal);
        $this->assertSame(PlanAggregation::Mean, $result->aggregation);
    }
}
