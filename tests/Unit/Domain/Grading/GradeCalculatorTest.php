<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Data\CalcAdjustment;
use App\Domain\Grading\Data\CalcExemption;
use App\Domain\Grading\Data\CalcSettings;
use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\Services\GradebookWorkflow;
use App\Domain\Grading\Services\GradeCalculator;
use App\Domain\Grading\Services\MarkParser;
use App\Domain\Grading\ValueObjects\AdjustmentType;
use App\Domain\Grading\ValueObjects\ExemptionMethod;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus as S;
use App\Domain\Grading\ValueObjects\MarkState;
use App\Domain\Grading\ValueObjects\SheetAction as A;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** «نظام الدرجات» — the calculation engine, the mark parser and the sheet workflow (ADR-026). */
final class GradeCalculatorTest extends TestCase
{
    /** @param  array<string, mixed>  $o */
    private static function item(int $id, ?int $parent, PlanItemKind $kind, array $o = []): PlanItemSnapshot
    {
        return new PlanItemSnapshot(
            id: $id,
            planId: 1,
            parentId: $parent,
            kind: $kind,
            title: $o['title'] ?? "item {$id}",
            termId: null,
            examTypeId: null,
            deliveryMode: $kind === PlanItemKind::Exam ? DeliveryMode::Theory : null,
            aggregation: $o['agg'] ?? ($kind === PlanItemKind::Group ? PlanAggregation::Mean : null),
            maxScore: $o['max'] ?? ($kind === PlanItemKind::Group ? null : '100.00'),
            weight: $o['weight'] ?? null,
            sortOrder: $o['sort'] ?? $id,
            passScore: $o['pass'] ?? null,
            isRequired: $o['required'] ?? true,
        );
    }

    private static function s(string $score): Mark
    {
        return new Mark(MarkState::Scored, $score);
    }

    private static function settings(?string $pass = '50.00', int $decimals = 2, ?string $cap = null): CalcSettings
    {
        return new CalcSettings($pass, '50.00', $decimals, $cap);
    }

    /** Iraqi-style year: term averages of monthly marks, a mid-year and a final, combined by weight. */
    private static function yearPlan(): array
    {
        return [
            self::item(1, null, PlanItemKind::Group, ['agg' => PlanAggregation::Weighted]),
            self::item(2, 1, PlanItemKind::Group, ['agg' => PlanAggregation::Mean, 'weight' => '25']),   // term 1 average
            self::item(3, 2, PlanItemKind::Exam),                                                         // month 1
            self::item(4, 2, PlanItemKind::Exam),                                                         // month 2
            self::item(5, 1, PlanItemKind::Exam, ['weight' => '25']),                                     // mid-year
            self::item(6, 1, PlanItemKind::Group, ['agg' => PlanAggregation::Mean, 'weight' => '25']),   // term 2 average
            self::item(7, 6, PlanItemKind::Exam),
            self::item(8, 6, PlanItemKind::Exam),
            self::item(9, 1, PlanItemKind::Exam, ['weight' => '25']),                                     // final
        ];
    }

    #[Test]
    public function weighted_year_of_term_averages(): void
    {
        $r = GradeCalculator::calculate(self::yearPlan(), [
            3 => self::s('60'), 4 => self::s('80'), 5 => self::s('50'), 7 => self::s('90'), 8 => self::s('70'), 9 => self::s('66'),
        ], self::settings());

        // term1 70, mid 50, term2 80, final 66 → (70+50+80+66)/4 = 66.5
        $this->assertSame('66.50', $r->rawScore);
        $this->assertSame('66.50', $r->finalScore);
        $this->assertSame('100.00', $r->maxScore);
        $this->assertSame(SubjectResultStatus::Passed, $r->status);
        $this->assertCount(9, $r->trace['nodes']);
    }

    #[Test]
    public function nested_practical_and_theoretical_components_with_independent_pass(): void
    {
        $items = [
            self::item(1, null, PlanItemKind::Group, ['agg' => PlanAggregation::Sum]),
            self::item(2, 1, PlanItemKind::Exam, ['max' => '80.00', 'pass' => '40.00', 'title' => 'عملي']),
            self::item(3, 2, PlanItemKind::Exercise, ['max' => '30.00']),
            self::item(4, 3, PlanItemKind::Part, ['max' => '20.00']),
            self::item(5, 3, PlanItemKind::Part, ['max' => '10.00']),
            self::item(6, 2, PlanItemKind::Exercise, ['max' => '50.00']),
            self::item(7, 1, PlanItemKind::Exam, ['max' => '20.00', 'title' => 'نظري']),
        ];
        $r = GradeCalculator::calculate($items, [4 => self::s('15'), 5 => self::s('5'), 6 => self::s('15'), 7 => self::s('20')], self::settings());

        // practical 35/80 (< its own pass 40), theory 20 → 55 ≥ 50 but the practical part failed.
        $this->assertSame('55.00', $r->rawScore);
        $this->assertSame(SubjectResultStatus::Failed, $r->status);
        $this->assertSame([2], $r->failedComponents);

        $ok = GradeCalculator::calculate($items, [4 => self::s('20'), 5 => self::s('5'), 6 => self::s('20'), 7 => self::s('5')], self::settings());
        $this->assertSame('50.00', $ok->rawScore);
        $this->assertSame(SubjectResultStatus::Passed, $ok->status);
    }

    #[Test]
    public function rounding_is_half_up_at_the_plan_decimals(): void
    {
        $items = [
            self::item(1, null, PlanItemKind::Group, ['agg' => PlanAggregation::Mean]),
            self::item(2, 1, PlanItemKind::Exam), self::item(3, 1, PlanItemKind::Exam), self::item(4, 1, PlanItemKind::Exam),
        ];
        $marks = [2 => self::s('50'), 3 => self::s('49.99'), 4 => self::s('49.995')];
        $marks[4] = self::s('50.00');
        // (50 + 49.99 + 50) / 3 = 49.99666… → 50.00 at two places, 50 at none
        $this->assertSame('50.00', GradeCalculator::calculate($items, $marks, self::settings())->rawScore);
        $this->assertSame('50', GradeCalculator::calculate($items, $marks, self::settings(decimals: 0))->rawScore);
        $this->assertSame('49.995', GradeCalculator::round('49.9949', 3));
        $this->assertSame('50.00', GradeCalculator::round('49.995', 2));
        $this->assertSame('49.99', GradeCalculator::round('49.9949', 2));
    }

    #[Test]
    public function a_missing_required_mark_makes_the_subject_incomplete_and_an_optional_one_is_prorated(): void
    {
        $r = GradeCalculator::calculate(self::yearPlan(), [3 => self::s('60'), 4 => self::s('80'), 5 => self::s('50')], self::settings());
        $this->assertNull($r->rawScore);
        $this->assertNull($r->finalScore);
        $this->assertSame(SubjectResultStatus::Incomplete, $r->status);

        $items = [
            self::item(1, null, PlanItemKind::Group, ['agg' => PlanAggregation::Sum]),
            self::item(2, 1, PlanItemKind::Exam, ['max' => '60.00']),
            self::item(3, 1, PlanItemKind::Exam, ['max' => '40.00', 'required' => false]),
        ];
        // optional 40 not entered: 45/60 prorated to the full 100 → 75
        $this->assertSame('75.00', GradeCalculator::calculate($items, [2 => self::s('45')], self::settings())->rawScore);
    }

    #[Test]
    public function absent_counts_zero_and_excused_is_left_out(): void
    {
        $items = [
            self::item(1, null, PlanItemKind::Group, ['agg' => PlanAggregation::Mean]),
            self::item(2, 1, PlanItemKind::Exam), self::item(3, 1, PlanItemKind::Exam),
        ];
        $absent = GradeCalculator::calculate($items, [2 => self::s('80'), 3 => new Mark(MarkState::Absent, null)], self::settings());
        $this->assertSame('40.00', $absent->rawScore);
        $this->assertSame(SubjectResultStatus::Failed, $absent->status);

        $excused = GradeCalculator::calculate($items, [2 => self::s('80'), 3 => new Mark(MarkState::Excused, null)], self::settings());
        $this->assertSame('80.00', $excused->rawScore);

        $allAbsent = GradeCalculator::calculate($items, [2 => new Mark(MarkState::Absent, null), 3 => new Mark(MarkState::Absent, null)], self::settings());
        $this->assertSame(SubjectResultStatus::Absent, $allAbsent->status);

        $allExcused = GradeCalculator::calculate($items, [2 => new Mark(MarkState::Excused, null), 3 => new Mark(MarkState::Excused, null)], self::settings());
        $this->assertSame(SubjectResultStatus::Incomplete, $allExcused->status, 'nothing to grade: no result is published');
    }

    #[Test]
    public function adjustments_are_added_capped_and_kept_within_the_maximum(): void
    {
        $items = [self::item(1, null, PlanItemKind::Exam)];
        $adj = [
            new CalcAdjustment(1, AdjustmentType::Decision, '4.00'),
            new CalcAdjustment(2, AdjustmentType::Decision, '3.00'),
            new CalcAdjustment(3, AdjustmentType::Administrative, '1.00'),
        ];
        $r = GradeCalculator::calculate($items, [1 => self::s('44')], self::settings(cap: '5.00'), $adj);
        $this->assertSame('44.00', $r->rawScore, 'the original grade is kept');
        $this->assertSame('6.00', $r->adjustmentTotal, 'decision marks capped at 5, plus 1');
        $this->assertSame('50.00', $r->finalScore);
        $this->assertSame(SubjectResultStatus::Passed, $r->status);

        $top = GradeCalculator::calculate($items, [1 => self::s('98')], self::settings(), [new CalcAdjustment(4, AdjustmentType::Authorized, '5.00')]);
        $this->assertSame('100.00', $top->finalScore);
    }

    #[Test]
    public function exemptions_follow_their_method_and_never_default_to_full_marks(): void
    {
        $items = [self::item(1, null, PlanItemKind::Exam)];
        $excluded = GradeCalculator::calculate($items, [], self::settings(), [], new CalcExemption(1, ExemptionMethod::Exclude, null));
        $this->assertSame(SubjectResultStatus::Exempt, $excluded->status);
        $this->assertNull($excluded->finalScore);

        $fixed = GradeCalculator::calculate($items, [], self::settings(), [], new CalcExemption(2, ExemptionMethod::FixedScore, '60.00'));
        $this->assertSame(SubjectResultStatus::Exempt, $fixed->status);
        $this->assertSame('60.00', $fixed->finalScore);
    }

    #[Test]
    public function the_pass_score_comes_from_the_subject_when_the_plan_has_none(): void
    {
        $items = [self::item(1, null, PlanItemKind::Exam, ['max' => '200.00'])];
        $r = GradeCalculator::calculate($items, [1 => self::s('99')], new CalcSettings(null, '50.00'));
        $this->assertSame('100.00', $r->passScore, '50 % of a 200 maximum');
        $this->assertSame(SubjectResultStatus::Failed, $r->status);
    }

    #[Test]
    public function the_calculation_is_deterministic(): void
    {
        $marks = [3 => self::s('60'), 4 => self::s('80'), 5 => self::s('50'), 7 => self::s('90'), 8 => self::s('70'), 9 => self::s('66')];
        $a = GradeCalculator::calculate(self::yearPlan(), $marks, self::settings());
        $b = GradeCalculator::calculate(self::yearPlan(), array_reverse($marks, true), self::settings());
        $this->assertSame($a->fingerprint, $b->fingerprint);
        $this->assertSame($a->trace, $b->trace);

        $marks[9] = self::s('67');
        $this->assertNotSame($a->fingerprint, GradeCalculator::calculate(self::yearPlan(), $marks, self::settings())->fingerprint);
    }

    #[Test]
    public function several_top_level_items_are_summed(): void
    {
        $items = [self::item(1, null, PlanItemKind::Exam, ['max' => '30.00']), self::item(2, null, PlanItemKind::Exam, ['max' => '70.00'])];
        $r = GradeCalculator::calculate($items, [1 => self::s('20'), 2 => self::s('40')], self::settings());
        $this->assertSame('60.00', $r->rawScore);
        $this->assertSame('100.00', $r->maxScore);
    }

    #[Test]
    public function the_parser_reads_numbers_absence_and_excuses(): void
    {
        $this->assertSame('17.50', MarkParser::parse(' ١٧٫٥ ', '20.00')->score);
        $this->assertSame(MarkState::Absent, MarkParser::parse('غ', '20.00')->state);
        $this->assertSame(MarkState::Excused, MarkParser::parse('م', '20.00')->state);
        $this->assertSame(MarkState::Missing, MarkParser::parse('', '20.00')->state);
        $this->assertSame('0.00', MarkParser::parse('0', '20.00')->score);

        $this->expectExceptionObject(GradingException::aboveMaximum());
        MarkParser::parse('20.5', '20.00');
    }

    #[Test]
    public function the_parser_refuses_text_and_negative_marks(): void
    {
        foreach (['abc', '-1', '1.234', '1e2'] as $bad) {
            try {
                MarkParser::parse($bad, '100.00');
                $this->fail("{$bad} accepted");
            } catch (GradingException $e) {
                $this->assertSame('grading.mark_invalid', $e->errorCode());
            }
        }
    }

    #[Test]
    public function the_sheet_workflow(): void
    {
        $this->assertSame(S::Submitted, GradebookWorkflow::next(S::Draft, A::Submitted));
        $this->assertSame(S::UnderReview, GradebookWorkflow::next(S::Submitted, A::Taken));
        $this->assertSame(S::Approved, GradebookWorkflow::next(S::UnderReview, A::Approved));
        $this->assertSame(S::Draft, GradebookWorkflow::next(S::UnderReview, A::Returned));
        $this->assertSame(S::Locked, GradebookWorkflow::next(S::Approved, A::Locked));
        $this->assertSame(S::Draft, GradebookWorkflow::next(S::Locked, A::Reopened));
        $this->assertSame([A::Submitted], GradebookWorkflow::available(S::Draft));
        $this->assertSame([A::Locked, A::Reopened], GradebookWorkflow::available(S::Approved));

        $this->expectExceptionObject(GradingException::transitionNotAllowed());
        GradebookWorkflow::next(S::Draft, A::Approved);
    }

    #[Test]
    public function a_chosen_state_takes_its_step_forward_or_back(): void
    {
        // Forward by the usual steps; back before approval by «إرجاع», after it by «إعادة فتح» (to draft, review or approved).
        $this->assertSame(A::Taken, GradebookWorkflow::route(S::Submitted, S::UnderReview));
        $this->assertSame(A::Approved, GradebookWorkflow::route(S::UnderReview, S::Approved));
        $this->assertSame(A::Locked, GradebookWorkflow::route(S::Approved, S::Locked));
        $this->assertSame(A::Returned, GradebookWorkflow::route(S::Submitted, S::Draft));
        $this->assertSame(A::Reopened, GradebookWorkflow::route(S::Approved, S::UnderReview));
        $this->assertSame(A::Reopened, GradebookWorkflow::route(S::Locked, S::Approved));
        $this->assertSame(S::UnderReview, GradebookWorkflow::next(S::Locked, A::Reopened, S::UnderReview));
        $this->assertSame(S::Approved, GradebookWorkflow::next(S::Locked, A::Reopened, S::Approved));
        $this->assertSame(S::Draft, GradebookWorkflow::next(S::Approved, A::Reopened, S::Draft));
        foreach ([[S::Draft, S::UnderReview], [S::Submitted, S::Locked], [S::Approved, S::Approved], [S::UnderReview, S::Submitted]] as [$from, $to]) {
            try {
                GradebookWorkflow::route($from, $to);
                $this->fail("{$from->name} → {$to->name} must be refused");
            } catch (GradingException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectExceptionObject(GradingException::transitionNotAllowed());
        GradebookWorkflow::next(S::Approved, A::Reopened, S::Approved);
    }
}
