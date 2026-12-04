<?php

namespace App\Domain\Exams\ValueObjects;

/**
 * «دالة» — the functions a calculated item may apply to its children (aggregation 4, owner's requests 2026-12-04),
 * named and grouped as in a spreadsheet's «Insert Function». Every function works on each child's share of its own
 * maximum (score ÷ max, shown as a percentage), so children with different maximums combine fairly; the item's mark =
 * the function's share × its maximum. Rounding functions (ROUND, CEILING …) round the average mark itself.
 *
 * Arguments: a number (`function_arg`, its kind in argKind()) and, for the conditional functions, a condition
 * (`function_params`: op, value %, then / else = average | max | min | sum | median | value, then_value / else_value %).
 */
enum PlanFunction: string
{
    // رياضية
    case Sum = 'sum';
    case Average = 'average';
    case RoundUpAverage = 'round_up_average';
    case Round = 'round';
    case RoundUp = 'roundup';
    case RoundDown = 'rounddown';
    case Int = 'int';
    case Trunc = 'trunc';
    case Ceiling = 'ceiling';
    case Floor = 'floor';
    case MRound = 'mround';
    case Sqrt = 'sqrt';
    case Power = 'power';
    case Product = 'product';
    case SumProduct = 'sumproduct';
    // إحصائية
    case Max = 'max';
    case Min = 'min';
    case Median = 'median';
    case Mode = 'mode';
    case Large = 'large';
    case Small = 'small';
    case GeoMean = 'geomean';
    case HarMean = 'harmean';
    case TrimMean = 'trimmean';
    case Percentile = 'percentile';
    case Quartile = 'quartile';
    case Count = 'count';
    case BestOf = 'best_of';
    case DropLowest = 'drop_lowest';
    // منطقية وشرطية
    case IfAverage = 'if';
    case AndAll = 'and';
    case OrAny = 'or';
    case CountIf = 'countif';
    case SumIf = 'sumif';
    case AverageIf = 'averageif';
    case MaxIfs = 'maxifs';
    case MinIfs = 'minifs';
    case PassRatio = 'pass_ratio';
    case AverageIfAllPass = 'average_if_all_pass';

    public const OPERATORS = ['>=', '>', '<=', '<', '=', '<>'];

    public const RESULTS = ['average', 'max', 'min', 'sum', 'median', 'value'];

    /** math | statistical | logical */
    public function category(): string
    {
        return match ($this) {
            self::Sum, self::Average, self::RoundUpAverage, self::Round, self::RoundUp, self::RoundDown, self::Int, self::Trunc,
            self::Ceiling, self::Floor, self::MRound, self::Sqrt, self::Power, self::Product, self::SumProduct => 'math',
            self::Max, self::Min, self::Median, self::Mode, self::Large, self::Small, self::GeoMean, self::HarMean, self::TrimMean,
            self::Percentile, self::Quartile, self::Count, self::BestOf, self::DropLowest => 'statistical',
            default => 'logical',
        };
    }

    /** The spreadsheet name shown in the library («Insert Function»). */
    public function excelName(): string
    {
        return match ($this) {
            self::RoundUpAverage => 'ROUNDUP(AVERAGE)',
            self::Mode => 'MODE.SNGL',
            self::Percentile => 'PERCENTILE.INC',
            self::Quartile => 'QUARTILE.INC',
            self::BestOf => 'AVERAGE(LARGE)',
            self::DropLowest => 'TRIMMEAN(LOW)',
            self::PassRatio => 'COUNTIF/COUNT',
            self::AverageIfAllPass => 'IF(AND,AVERAGE,MIN)',
            default => strtoupper($this->value),
        };
    }

    /** digits | step | power | k | percent | quartile | null */
    public function argKind(): ?string
    {
        return match ($this) {
            self::Round, self::RoundUp, self::RoundDown, self::Trunc => 'digits',
            self::Ceiling, self::Floor, self::MRound => 'step',
            self::Power => 'power',
            self::Large, self::Small, self::BestOf, self::DropLowest => 'k',
            self::TrimMean, self::Percentile, self::PassRatio, self::AverageIfAllPass => 'percent',
            self::Quartile => 'quartile',
            default => null,
        };
    }

    public function needsArgument(): bool
    {
        return $this->argKind() !== null;
    }

    /** IF / AND / OR / COUNTIF / SUMIF / AVERAGEIF / MAXIFS / MINIFS take a condition. */
    public function conditional(): bool
    {
        return in_array($this, [self::IfAverage, self::AndAll, self::OrAny, self::CountIf, self::SumIf, self::AverageIf, self::MaxIfs, self::MinIfs], true);
    }

    /** IF / AND / OR also choose what to give when the condition holds and when it does not. */
    public function branches(): bool
    {
        return in_array($this, [self::IfAverage, self::AndAll, self::OrAny], true);
    }

    public function defaultArgument(): ?string
    {
        return match ($this->argKind()) {
            'digits' => '0.00',
            'step' => '1.00',
            'power' => '2.00',
            'k' => '1.00',
            'percent' => match ($this) {
                self::TrimMean => '20.00',
                default => '50.00',
            },
            'quartile' => '2.00',
            default => null,
        };
    }

    public function acceptsArgument(string $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }
        $whole = bccomp($value, (string) (int) $value, 2) === 0;
        $between = static fn (string $min, string $max): bool => bccomp($value, $min, 2) >= 0 && bccomp($value, $max, 2) <= 0;

        return match ($this->argKind()) {
            'digits' => $whole && $between('0', '4'),
            'step' => bccomp($value, '0', 2) > 0 && $between('0', '100'),
            'power' => bccomp($value, '0', 2) > 0 && $between('0', '5'),
            'k' => $whole && $between('1', '50'),
            'percent' => match ($this) {
                self::TrimMean, self::Percentile => $between('0', '100') && ($this !== self::TrimMean || bccomp($value, '100', 2) < 0),
                default => bccomp($value, '0', 2) > 0 && $between('0', '100'),
            },
            'quartile' => $whole && $between('0', '4'),
            default => false,
        };
    }

    /**
     * Normalized condition of a conditional function, or null when it is not valid.
     *
     * @param  array<string, mixed>|null  $params
     * @return array{op: string, value: string, then?: string, else?: string, then_value?: string, else_value?: string}|null
     */
    public function normalizeParams(?array $params): ?array
    {
        if (! $this->conditional()) {
            return null;
        }
        $op = (string) ($params['op'] ?? '');
        $value = (string) ($params['value'] ?? '');
        if (! in_array($op, self::OPERATORS, true) || ! self::percent($value)) {
            return null;
        }
        $out = ['op' => $op, 'value' => bcadd($value, '0', 2)];
        if ($this->branches()) {
            foreach (['then' => 'average', 'else' => 'min'] as $key => $default) {
                $result = (string) ($params[$key] ?? $default);
                if (! in_array($result, self::RESULTS, true)) {
                    return null;
                }
                $out[$key] = $result;
                if ($result === 'value') {
                    $v = (string) ($params[$key.'_value'] ?? '');
                    if (! self::percent($v)) {
                        return null;
                    }
                    $out[$key.'_value'] = bcadd($v, '0', 2);
                }
            }
        }

        return $out;
    }

    private static function percent(string $v): bool
    {
        return is_numeric($v) && bccomp($v, '0', 2) >= 0 && bccomp($v, '100', 2) <= 0;
    }
}
