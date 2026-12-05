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
 *   approved / locked ─reopen→ under review, locked ─reopen→ approved (reason, grades.correct; owner's request
 *   2026-12-05: a state may be set back one or more steps from the review list)
 */
final class GradebookWorkflow
{
    public static function next(S $from, A $action, ?S $target = null): S
    {
        // A reopen may stop short of the draft: back to review (from approved / locked) or to approved (from locked).
        if ($action === A::Reopened && $target !== null && $target !== S::Draft) {
            $ok = ($target === S::UnderReview && ($from === S::Approved || $from === S::Locked))
                || ($target === S::Approved && $from === S::Locked);

            return $ok ? $target : throw GradingException::transitionNotAllowed();
        }
        $to = match ([$from, $action]) {
            [S::Draft, A::Submitted] => S::Submitted,
            [S::Submitted, A::Taken] => S::UnderReview,
            [S::Submitted, A::Approved], [S::UnderReview, A::Approved] => S::Approved,
            [S::Submitted, A::Returned], [S::UnderReview, A::Returned] => S::Draft,
            [S::Approved, A::Locked] => S::Locked,
            [S::Approved, A::Reopened], [S::Locked, A::Reopened] => S::Draft,
            default => null,
        };

        if ($to === null || ($target !== null && $to !== $target)) {
            throw GradingException::transitionNotAllowed();
        }

        return $to;
    }

    /**
     * The step that takes a sheet from its state to the chosen one (the review list sets a state, owner's request
     * 2026-12-05): forward by the usual steps, back by «إرجاع» (before approval) or «إعادة فتح» (after it).
     */
    public static function route(S $from, S $to): A
    {
        return match (true) {
            $to === S::UnderReview && $from === S::Submitted => A::Taken,
            $to === S::Approved && ($from === S::Submitted || $from === S::UnderReview) => A::Approved,
            $to === S::Locked && $from === S::Approved => A::Locked,
            $to === S::Draft && ($from === S::Submitted || $from === S::UnderReview) => A::Returned,
            $to === S::Draft && ($from === S::Approved || $from === S::Locked),
            $to === S::UnderReview && ($from === S::Approved || $from === S::Locked),
            $to === S::Approved && $from === S::Locked => A::Reopened,
            default => throw GradingException::transitionNotAllowed(),
        };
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
