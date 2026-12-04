<?php

namespace App\Domain\Grading\Services;

use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus as S;
use App\Domain\Grading\ValueObjects\SheetAction as A;

/**
 * The gradebook sheet workflow (ADR-026):
 *   draft ─submit→ submitted ─take→ under review ─approve→ approved ─lock→ locked
 *   submitted / under review ─return→ draft (reason) · submitted ─approve→ approved
 *   approved / locked ─reopen→ draft (reason, grades.correct)
 */
final class GradebookWorkflow
{
    public static function next(S $from, A $action): S
    {
        $to = match ([$from, $action]) {
            [S::Draft, A::Submitted] => S::Submitted,
            [S::Submitted, A::Taken] => S::UnderReview,
            [S::Submitted, A::Approved], [S::UnderReview, A::Approved] => S::Approved,
            [S::Submitted, A::Returned], [S::UnderReview, A::Returned] => S::Draft,
            [S::Approved, A::Locked] => S::Locked,
            [S::Approved, A::Reopened], [S::Locked, A::Reopened] => S::Draft,
            default => null,
        };

        return $to ?? throw GradingException::transitionNotAllowed();
    }

    /** The steps offered on a sheet in this status (the page hides the others). */
    public static function available(S $status): array
    {
        return array_values(array_filter(
            [A::Submitted, A::Taken, A::Approved, A::Returned, A::Locked, A::Reopened],
            static function (A $action) use ($status): bool {
                try {
                    self::next($status, $action);

                    return true;
                } catch (GradingException) {
                    return false;
                }
            },
        ));
    }
}
