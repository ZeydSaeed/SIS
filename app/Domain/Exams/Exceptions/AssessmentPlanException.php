<?php

namespace App\Domain\Exams\Exceptions;

use App\Domain\Shared\Exceptions\SisDomainException;

/** Assessment-plan refusals carry stable codes (exams.plans.*) that the pages localize. */
final class AssessmentPlanException extends SisDomainException
{
    public static function invalidCode(): self
    {
        return new self('Plan code must be 1–30 characters (letters in any language, digits or symbols).', 'exams.plans.code_invalid');
    }

    public static function invalidName(): self
    {
        return new self('Plan name must be 1–150 characters.', 'exams.plans.name_invalid');
    }

    public static function codeTaken(): self
    {
        return new self('Another plan of this year already uses this code.', 'exams.plans.code_taken');
    }

    public static function invalidTitle(): self
    {
        return new self('An item title must be 1–150 characters.', 'exams.plans.title_invalid');
    }

    public static function invalidKind(): self
    {
        return new self('Unknown plan item kind.', 'exams.plans.kind_invalid');
    }

    public static function invalidSources(): self
    {
        return new self('An item is computed from other items of the scheme that have a mark, never from itself.', 'exams.plans.sources_invalid');
    }

    public static function invalidScore(): self
    {
        return new self('A maximum mark must be a number above 0 and at most 1000, with up to two decimals.', 'exams.plans.score_invalid');
    }

    public static function invalidWeight(): self
    {
        return new self('A weight must be a number from 0 to 100, with up to two decimals.', 'exams.plans.weight_invalid');
    }

    public static function deliveryRequired(): self
    {
        return new self('An exam needs a delivery mode (theory, practical, applied, electronic, in person or other).', 'exams.plans.delivery_required');
    }

    public static function aggregationRequired(): self
    {
        return new self('A group needs an aggregation (average, sum or weighted).', 'exams.plans.aggregation_required');
    }

    public static function scoreRequired(): self
    {
        return new self('This item needs a maximum mark.', 'exams.plans.score_required');
    }

    public static function parentNotAllowed(): self
    {
        return new self('This kind of item cannot be placed there (group → group/exam → exercise → part).', 'exams.plans.parent_invalid');
    }

    public static function cycle(): self
    {
        return new self('An item cannot be moved inside itself.', 'exams.plans.move_cycle');
    }

    public static function notDraft(): self
    {
        return new self('Only a draft plan can be changed; create a new version of an active plan.', 'exams.plans.not_draft');
    }

    public static function notActive(): self
    {
        return new self('Only an active plan can be retired.', 'exams.plans.not_active');
    }

    public static function versionFromDraft(): self
    {
        return new self('A draft is already editable; a new version is made from an active or retired plan.', 'exams.plans.version_from_draft');
    }

    public static function draftVersionExists(): self
    {
        return new self('A draft version of this plan already exists.', 'exams.plans.draft_exists');
    }

    public static function notReady(): self
    {
        return new self('The plan has open issues and cannot be activated yet.', 'exams.plans.not_ready');
    }

    public static function scopeConflict(): self
    {
        return new self('Another active plan of this year already covers exactly the same scope.', 'exams.plans.scope_conflict');
    }

    public static function scopeInvalid(): self
    {
        return new self('A scope refers to a branch, specialization, class, section or subject that does not belong to the school.', 'exams.plans.scope_invalid');
    }

    public static function tooManyItems(): self
    {
        return new self('A plan can hold at most 500 items, added at most 20 at a time.', 'exams.plans.too_many_items');
    }

    public static function lookupInvalid(): self
    {
        return new self('The term or mark type does not belong to the plan\'s school and year.', 'exams.plans.lookup_invalid');
    }

    public static function yearInvalid(): self
    {
        return new self('The academic year does not exist.', 'exams.plans.year_invalid');
    }

    public static function templateNeedsTerms(): self
    {
        return new self('The year needs at least two terms to apply the default template.', 'exams.plans.template_terms');
    }

    public static function notFound(): self
    {
        return new self('The plan or item does not exist in the current school.', 'exams.plans.not_found');
    }

    public static function itemInUse(): self
    {
        return new self('Marks were entered on this item: its maximum cannot change and it cannot be removed.', 'exams.plans.item_in_use');
    }

    public static function inUse(): self
    {
        return new self('This scheme already has sheets, grades or results, or a newer version: it cannot be deleted.', 'exams.plans.in_use');
    }
}
