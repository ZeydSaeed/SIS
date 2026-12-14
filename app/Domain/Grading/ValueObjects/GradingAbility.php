<?php

namespace App\Domain\Grading\ValueObjects;

/** What a user may do in «نظام الدرجات» — mapped to existing permissions (GRADING-SYSTEM-DESIGN §E, no new codes). */
enum GradingAbility: string
{
    case View = 'view';
    /** Enter marks for the subjects, places and parts of the user's own teaching assignments. */
    case EnterOwn = 'enter_own';
    /** Enter marks for every subject and section of the school. */
    case EnterAny = 'enter_any';
    /** Review, approve, return and lock sheets. */
    case Approve = 'approve';
    /**
     * Approve a sheet the user submitted (no second person) — the system administrator only (owner's request,
     * 2026-12-14, PD-031); everyone else keeps the four-eyes rule.
     */
    case ApproveOwn = 'approve_own';
    /** Reopen approved sheets and correct finalized marks. */
    case Correct = 'correct';
    /** Manage grading schemes (plans), periods and components. */
    case Configure = 'configure';
    /** Propose adjustments and exemptions. */
    case Propose = 'propose';
    /** Approve or reject adjustments and exemptions. */
    case Decide = 'decide';
    /** Preview and commit result calculations. */
    case Calculate = 'calculate';
    /** Publish calculated results to the students and withdraw them (results.publish only, DEC-003 / DEC-077). */
    case Publish = 'publish';
}
