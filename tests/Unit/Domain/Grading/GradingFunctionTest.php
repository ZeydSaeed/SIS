<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Exceptions\AssessmentPlanException;
use App\Domain\Exams\Services\AssessmentPlanRules;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanFunction;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Data\CalcSettings;
use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Services\GradeCalculator;
use App\Domain\Grading\ValueObjects\MarkState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** «دالة» — a calculated item applying a library function to its children (owner's request, 2026-12-04). */
final class GradingFunctionTest extends TestCase
{
    /** One group (id 1) over four marks of 100: 90, 40, 70, 60 — the function's mark of the group. */
    private static function mark(PlanFunction $function, ?string $arg = null, array $scores = ['90', '40', '70', '60'], array $pass = [], ?array $params = null): string
    {
        $items = [new PlanItemSnapshot(1, 1, null, PlanItemKind::Group, 'g', null, null, null, PlanAggregation::Formula, null, null, 1, function: $function, functionArg: $arg, functionParams: $params)];
        $marks = [];
        foreach ($scores as $i => $score) {
            $id = $i + 2;
            $items[] = new PlanItemSnapshot($id, 1, 1, PlanItemKind::Exam, "m{$id}", null, null, DeliveryMode::Theory, null, '100.00', null, $id, passScore: $pass[$i] ?? null);
            $marks[$id] = new Mark(MarkState::Scored, $score);
        }

        return (string) GradeCalculator::calculate($items, $marks, new CalcSettings('50.00', '50.00', 2, null))->rawScore;
    }

    /** @return iterable<string, array{0: PlanFunction, 1: ?string, 2: string}> */
    public static function cases(): iterable
    {
        yield 'sum (max = 400)' => [PlanFunction::Sum, null, '260.00'];
        yield 'average' => [PlanFunction::Average, null, '65.00'];
        yield 'max' => [PlanFunction::Max, null, '90.00'];
        yield 'min' => [PlanFunction::Min, null, '40.00'];
        yield 'median (even count)' => [PlanFunction::Median, null, '65.00'];
        yield 'best 2' => [PlanFunction::BestOf, '2.00', '80.00'];
        yield 'drop lowest 1' => [PlanFunction::DropLowest, '1.00', '73.33'];
        yield 'pass ratio at 50%' => [PlanFunction::PassRatio, '50.00', '75.00'];
        yield 'average unless one fails → the lowest' => [PlanFunction::AverageIfAllPass, '50.00', '40.00'];
    }

    #[Test]
    #[DataProvider('cases')]
    public function each_function_gives_its_mark(PlanFunction $function, ?string $arg, string $expected): void
    {
        $this->assertSame($expected, self::mark($function, $arg));
    }

    #[Test]
    public function round_up_average_rounds_to_the_next_whole_mark(): void
    {
        $this->assertSame('74.00', self::mark(PlanFunction::RoundUpAverage, null, ['73', '74', '74']));
        $this->assertSame('73.67', self::mark(PlanFunction::Average, null, ['73', '74', '74']));
    }

    #[Test]
    public function average_if_all_pass_gives_the_average_when_every_item_passes(): void
    {
        $this->assertSame('65.00', self::mark(PlanFunction::AverageIfAllPass, '40.00'));
    }

    #[Test]
    public function a_child_own_pass_score_wins_over_the_percentage(): void
    {
        // 90 ≥ 95? no — the first child has its own pass 95; the others pass at 50%: 70 and 60 pass, 40 fails.
        $this->assertSame('50.00', self::mark(PlanFunction::PassRatio, '50.00', pass: ['95.00']));
    }

    #[Test]
    public function the_function_is_part_of_the_fingerprint(): void
    {
        $a = self::calc(PlanFunction::Max);
        $b = self::calc(PlanFunction::Min);
        $this->assertNotSame($a->fingerprint, $b->fingerprint);
        $this->assertSame(['code' => 'max', 'arg' => null, 'params' => null], collect($a->trace['nodes'])->firstWhere('id', 1)['function']);
    }

    private static function calc(PlanFunction $f): \App\Domain\Grading\Data\SubjectCalculation
    {
        $items = [
            new PlanItemSnapshot(1, 1, null, PlanItemKind::Group, 'g', null, null, null, PlanAggregation::Formula, null, null, 1, function: $f),
            new PlanItemSnapshot(2, 1, 1, PlanItemKind::Exam, 'a', null, null, DeliveryMode::Theory, null, '100.00', null, 2),
            new PlanItemSnapshot(3, 1, 1, PlanItemKind::Exam, 'b', null, null, DeliveryMode::Theory, null, '100.00', null, 3),
        ];

        return GradeCalculator::calculate($items, [2 => new Mark(MarkState::Scored, '80'), 3 => new Mark(MarkState::Scored, '60')], new CalcSettings('50.00', '50.00', 2, null));
    }

    #[Test]
    public function rules_require_a_known_function_and_a_valid_number(): void
    {
        $f = AssessmentPlanRules::fields(1, 'g', null, null, null, 4, null, null, function: 'best_of', functionArg: '3');
        $this->assertSame(PlanFunction::BestOf, $f->function);
        $this->assertSame('3.00', $f->functionArg);

        $plain = AssessmentPlanRules::fields(1, 'g', null, null, null, 1, null, null, function: 'max', functionArg: '5');
        $this->assertNull($plain->function, 'a function is kept only with aggregation 4');
        $this->assertNull($plain->functionArg);

        $default = AssessmentPlanRules::fields(1, 'g', null, null, null, 4, null, null, function: 'pass_ratio');
        $this->assertSame('50.00', $default->functionArg);

        foreach ([['nope', null], ['best_of', '0'], ['best_of', '2.5'], ['pass_ratio', '120']] as [$code, $arg]) {
            try {
                AssessmentPlanRules::fields(1, 'g', null, null, null, 4, null, null, function: $code, functionArg: $arg);
                $this->fail("{$code} {$arg} should be refused");
            } catch (AssessmentPlanException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @return iterable<string, array{0: PlanFunction, 1: ?string, 2: ?array<string, string>, 3: list<string>, 4: string}> */
    public static function library(): iterable
    {
        $set = ['90', '40', '70', '60'];
        $odd = ['73', '74', '74'];
        yield 'ROUND' => [PlanFunction::Round, '0', null, $odd, '74.00'];
        yield 'ROUNDUP 1' => [PlanFunction::RoundUp, '1', null, $odd, '73.70'];
        yield 'ROUNDDOWN 1' => [PlanFunction::RoundDown, '1', null, $odd, '73.60'];
        yield 'INT' => [PlanFunction::Int, null, null, $odd, '73.00'];
        yield 'CEILING 5' => [PlanFunction::Ceiling, '5', null, $odd, '75.00'];
        yield 'FLOOR 5' => [PlanFunction::Floor, '5', null, $odd, '70.00'];
        yield 'MROUND 5' => [PlanFunction::MRound, '5', null, $odd, '75.00'];
        yield 'SQRT' => [PlanFunction::Sqrt, null, null, $set, '80.62'];
        yield 'POWER 2' => [PlanFunction::Power, '2', null, $set, '42.25'];
        yield 'PRODUCT' => [PlanFunction::Product, null, null, $set, '15.12'];
        yield 'LARGE 2' => [PlanFunction::Large, '2', null, $set, '70.00'];
        yield 'SMALL 2' => [PlanFunction::Small, '2', null, $set, '60.00'];
        yield 'GEOMEAN' => [PlanFunction::GeoMean, null, null, $set, '62.36'];
        yield 'HARMEAN' => [PlanFunction::HarMean, null, null, $set, '59.64'];
        yield 'TRIMMEAN 50%' => [PlanFunction::TrimMean, '50', null, $set, '65.00'];
        yield 'PERCENTILE 50' => [PlanFunction::Percentile, '50', null, $set, '65.00'];
        yield 'QUARTILE 1' => [PlanFunction::Quartile, '1', null, $set, '55.00'];
        yield 'COUNT' => [PlanFunction::Count, null, null, $set, '100.00'];
        yield 'MODE' => [PlanFunction::Mode, null, null, ['80', '80', '60'], '80.00'];
        yield 'COUNTIF >= 60' => [PlanFunction::CountIf, null, ['op' => '>=', 'value' => '60'], $set, '75.00'];
        yield 'SUMIF >= 60' => [PlanFunction::SumIf, null, ['op' => '>=', 'value' => '60'], $set, '55.00'];
        yield 'AVERAGEIF >= 60' => [PlanFunction::AverageIf, null, ['op' => '>=', 'value' => '60'], $set, '73.33'];
        yield 'MAXIFS < 60' => [PlanFunction::MaxIfs, null, ['op' => '<', 'value' => '60'], $set, '40.00'];
        yield 'MINIFS >= 60' => [PlanFunction::MinIfs, null, ['op' => '>=', 'value' => '60'], $set, '60.00'];
        yield 'IF avg >= 60 → average' => [PlanFunction::IfAverage, null, ['op' => '>=', 'value' => '60', 'then' => 'average', 'else' => 'min'], $set, '65.00'];
        yield 'IF avg >= 70 else 50' => [PlanFunction::IfAverage, null, ['op' => '>=', 'value' => '70', 'then' => 'max', 'else' => 'value', 'else_value' => '50'], $set, '50.00'];
        yield 'AND all >= 40' => [PlanFunction::AndAll, null, ['op' => '>=', 'value' => '40', 'then' => 'average', 'else' => 'min'], $set, '65.00'];
        yield 'OR any >= 95' => [PlanFunction::OrAny, null, ['op' => '>=', 'value' => '95', 'then' => 'max', 'else' => 'min'], $set, '40.00'];
    }

    #[Test]
    #[DataProvider('library')]
    public function the_spreadsheet_library_gives_its_mark(PlanFunction $function, ?string $arg, ?array $params, array $scores, string $expected): void
    {
        $this->assertSame($expected, self::mark($function, $arg, $scores, params: $params));
    }

    #[Test]
    public function the_library_has_more_than_thirty_functions_and_checks_conditions(): void
    {
        $this->assertGreaterThan(30, count(PlanFunction::cases()));
        $this->assertNull(PlanFunction::CountIf->normalizeParams(['op' => '=>', 'value' => '5']));
        $this->assertNull(PlanFunction::IfAverage->normalizeParams(['op' => '>=', 'value' => '50', 'then' => 'value']));
        $this->assertSame(['op' => '<', 'value' => '50.00'], PlanFunction::CountIf->normalizeParams(['op' => '<', 'value' => '50']));
        $this->expectException(AssessmentPlanException::class);
        AssessmentPlanRules::fields(1, 'g', null, null, null, 4, null, null, function: 'countif');
    }

    #[Test]
    public function school_types_are_accepted_from_100(): void
    {
        $exam = AssessmentPlanRules::fields(2, 'e', null, null, 1, null, '100', null, componentType: 120, evaluationType: 101);
        $this->assertSame(120, $exam->componentType);
        $this->assertSame(101, $exam->evaluationType);
        $group = AssessmentPlanRules::fields(1, 'g', null, null, null, 1, null, null, evaluationType: 101);
        $this->assertNull($group->evaluationType, 'an evaluation type belongs to an assessment period only');

        $this->expectException(AssessmentPlanException::class);
        AssessmentPlanRules::fields(2, 'e', null, null, 1, null, '100', null, componentType: 50);
    }
}
