<?php

namespace App\Domain\Grading\Services;

use App\Domain\Grading\ValueObjects\DecisionStatus;
use App\Domain\Grading\ValueObjects\ExemptionMethod;

/**
 * «القرارات والإضافات» (owner's request, 2026-12-05): the subject mark before a decision and after it, read from the
 * student's current result. A decision already counted in that result shows the mark without it and with it; one not
 * counted yet (proposed, or approved and not applied) shows the current mark and the expected one; a rejected or
 * cancelled decision changes nothing. Marks stay within 0 … maximum.
 */
final class DecisionEffect
{
    /**
     * @return array{before: ?string, after: ?string, expected: bool, excluded: bool}
     */
    public static function adjustment(?string $final, ?string $max, string $amount, DecisionStatus $status, bool $applied): array
    {
        if ($final === null) {
            return ['before' => null, 'after' => null, 'expected' => false, 'excluded' => false];
        }
        if ($applied) {
            return ['before' => self::clamp(bcsub($final, $amount, 2), $max), 'after' => self::clamp($final, $max), 'expected' => false, 'excluded' => false];
        }
        $live = $status === DecisionStatus::Proposed || $status === DecisionStatus::Approved;

        return [
            'before' => self::clamp($final, $max),
            'after' => $live ? self::clamp(bcadd($final, $amount, 2), $max) : self::clamp($final, $max),
            'expected' => $live,
            'excluded' => false,
        ];
    }

    /**
     * @return array{before: ?string, after: ?string, expected: bool, excluded: bool}
     */
    public static function exemption(?string $raw, ?string $final, ?string $max, ExemptionMethod $method, ?string $score, DecisionStatus $status, bool $applied): array
    {
        $before = $applied ? $raw : $final;
        if ($before === null && $final === null) {
            return ['before' => null, 'after' => null, 'expected' => false, 'excluded' => false];
        }
        $live = $applied || $status === DecisionStatus::Proposed || $status === DecisionStatus::Approved;
        if (! $live) {
            return ['before' => self::clamp($before, $max), 'after' => self::clamp($before, $max), 'expected' => false, 'excluded' => false];
        }
        $excluded = $method === ExemptionMethod::Exclude;

        return [
            'before' => self::clamp($before, $max),
            'after' => $excluded ? null : self::clamp($score, $max),
            'expected' => ! $applied,
            'excluded' => $excluded,
        ];
    }

    private static function clamp(?string $value, ?string $max): ?string
    {
        if ($value === null) {
            return null;
        }
        if (bccomp($value, '0', 2) < 0) {
            return '0.00';
        }

        return $max !== null && bccomp($value, $max, 2) > 0 ? bcadd($max, '0', 2) : bcadd($value, '0', 2);
    }
}
