<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Exceptions\AssessmentPlanException;
use App\Domain\Exams\Services\AssessmentPlanRules;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Data\CalcSettings;
use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Services\GradeCalculator;
use App\Domain\Grading\ValueObjects\MarkState;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * «عنوان» + «يُحسب من» + «الدرجة النهائية» (owner's request, 2026-12-04): the owner's own layout —
 * الفصل الأول (عنوان: شهر 1، شهر 2، معدل الفصل الأول = متوسط)، نصف السنة، الفصل الثاني (كذلك)،
 * السعي السنوي = متوسط (معدل الأول، نصف السنة، معدل الثاني)، الامتحان النهائي، الدرجة النهائية = متوسط (السعي، النهائي).
 */
final class HeadingSourcesTest extends TestCase
{
    private static function entered(int $id, ?int $parent): PlanItemSnapshot
    {
        return new PlanItemSnapshot($id, 1, $parent, PlanItemKind::Exam, "e{$id}", null, null, DeliveryMode::Theory, null, '100.00', null, $id);
    }

    private static function computed(int $id, ?int $parent, array $sources, bool $final = false): PlanItemSnapshot
    {
        return new PlanItemSnapshot($id, 1, $parent, PlanItemKind::Group, "c{$id}", null, null, null, PlanAggregation::Mean, null, null, $id, sources: $sources, isFinal: $final);
    }

    private static function heading(int $id): PlanItemSnapshot
    {
        return new PlanItemSnapshot($id, 1, null, PlanItemKind::Group, "h{$id}", null, null, null, null, null, null, $id);
    }

    /** @return list<PlanItemSnapshot> */
    private static function scheme(bool $final = true): array
    {
        return [
            self::heading(1), self::entered(2, 1), self::entered(3, 1), self::computed(4, 1, [2, 3]),
            self::entered(5, null),
            self::heading(6), self::entered(7, 6), self::entered(8, 6), self::computed(9, 6, [7, 8]),
            self::computed(10, null, [4, 5, 9]),
            self::entered(11, null),
            self::computed(12, null, [10, 11], $final),
        ];
    }

    private static function marks(): array
    {
        $m = static fn (string $v): Mark => new Mark(MarkState::Scored, $v);

        return [2 => $m('80'), 3 => $m('60'), 5 => $m('50'), 7 => $m('90'), 8 => $m('70'), 11 => $m('40')];
    }

    #[Test]
    public function the_final_item_is_the_subject_mark_and_sources_feed_each_average(): void
    {
        $calc = GradeCalculator::calculate(self::scheme(), self::marks(), new CalcSettings('50.00', '50.00', 2, null));
        $nodes = collect($calc->trace['nodes'])->keyBy('id');

        $this->assertSame('70.00', $nodes[4]['score'], 'معدل الفصل الأول');
        $this->assertSame('80.00', $nodes[9]['score'], 'معدل الفصل الثاني');
        $this->assertSame('66.67', $nodes[10]['score'], 'السعي السنوي');
        $this->assertSame('53.34', $calc->rawScore, 'الدرجة النهائية = متوسط السعي والنهائي');
        $this->assertSame('100.00', $calc->maxScore);
        $this->assertSame('heading', $nodes[1]['state']);
        $this->assertSame([10, 11], $nodes[12]['sources']);
    }

    #[Test]
    public function without_a_final_item_the_last_top_level_mark_is_used(): void
    {
        $calc = GradeCalculator::calculate(self::scheme(false), self::marks(), new CalcSettings('50.00', '50.00', 2, null));
        $this->assertSame('53.34', $calc->rawScore);
    }

    #[Test]
    public function a_missing_required_mark_leaves_the_subject_incomplete(): void
    {
        $marks = self::marks();
        unset($marks[7]);
        $calc = GradeCalculator::calculate(self::scheme(), $marks, new CalcSettings('50.00', '50.00', 2, null));
        $this->assertNull($calc->rawScore);
    }

    #[Test]
    public function a_scheme_code_takes_any_letters_digits_or_symbols(): void
    {
        foreach (['VOC', 'مهني-١', 'خطة #2 (أ)', 'A/B_1'] as $code) {
            $this->assertSame($code, AssessmentPlanRules::code($code));
        }
        foreach (['', str_repeat('م', 31), "a	b"] as $bad) {
            try {
                AssessmentPlanRules::code($bad);
                $this->fail('refused: '.$bad);
            } catch (AssessmentPlanException $e) {
                $this->assertSame('exams.plans.code_invalid', $e->errorCode());
            }
        }
    }

    #[Test]
    public function sources_never_loop_or_point_at_headings(): void
    {
        $items = self::scheme();
        AssessmentPlanRules::assertSources($items, 10, [4, 5, 9]);
        $this->addToAssertionCount(1);
        foreach ([[12], [1], [10], [99]] as $bad) {
            try {
                AssessmentPlanRules::assertSources($items, 10, $bad);
                $this->fail('refused: '.json_encode($bad));
            } catch (AssessmentPlanException $e) {
                $this->assertSame('exams.plans.sources_invalid', $e->errorCode());
            }
        }
        $heading = AssessmentPlanRules::fields(1, 'الفصل الأول', null, null, null, null, null, null);
        $this->assertTrue((new PlanItemSnapshot(1, 1, null, $heading->kind, 'h', null, null, null, $heading->aggregation, null, null, 1))->isHeading());
    }
}
