<?php

namespace App\Domain\Grading\Exceptions;

use App\Domain\Shared\Exceptions\SisDomainException;

/** «نظام الدرجات» refusals carry stable codes (grading.*) that the pages localize. */
final class GradingException extends SisDomainException
{
    public static function invalidMark(): self
    {
        return new self('A mark is a number from 0 to the maximum with up to two decimals, or absent / excused.', 'grading.mark_invalid');
    }

    public static function aboveMaximum(): self
    {
        return new self('A mark cannot exceed the maximum of its column.', 'grading.mark_above_max');
    }

    public static function transitionNotAllowed(): self
    {
        return new self('This step is not allowed from the sheet\'s current status.', 'grading.sheet.transition_invalid');
    }

    public static function sheetNotEditable(): self
    {
        return new self('Marks can only be typed while the sheet is a draft.', 'grading.sheet.not_editable');
    }

    public static function staleSheet(): self
    {
        return new self('Someone else changed this sheet; reload it and try again.', 'grading.sheet.stale');
    }

    public static function noteRequired(): self
    {
        return new self('A reason is required for this step.', 'grading.note_required');
    }

    public static function ownApproval(): self
    {
        return new self('The person who submitted the sheet cannot approve it.', 'grading.sheet.own_approval');
    }

    public static function incompleteSheet(): self
    {
        return new self('Every required mark must be entered before the sheet is submitted.', 'grading.sheet.incomplete');
    }

    public static function notFound(): self
    {
        return new self('Not found.', 'grading.not_found');
    }

    public static function noPlan(): self
    {
        return new self('No active grading scheme applies to this subject and section.', 'grading.no_plan');
    }

    public static function notAssigned(): self
    {
        return new self('You are not assigned to teach this subject, section or component.', 'grading.not_assigned');
    }

    public static function forbidden(): self
    {
        return new self('You do not have permission for this action.', 'grading.forbidden');
    }

    /** «النتائج» › entry window / teacher access (DEC-077): the teachers' mark entry is closed here or now. */
    public static function entryClosed(): self
    {
        return new self('Mark entry is closed for teachers here (results › entry window / teacher access).', 'grading.entry_closed');
    }

    /** «اللجنة الامتحانية» (PD-016): the committee's deadline for this sheet has passed and the teacher has no extension. */
    public static function deadlinePassed(): self
    {
        return new self('The committee deadline for entering these marks has passed; ask the committee for an extension.', 'grading.deadline_passed');
    }

    /** «اللجنة الامتحانية»: the committee's entry window for this sheet has not opened yet. */
    public static function entryNotOpen(): self
    {
        return new self('Mark entry for this sheet has not opened yet (committee deadlines).', 'grading.entry_not_open');
    }

    /**
     * Publishing (DEC-077): every gradebook sheet of the section must be approved or locked, and every active student
     * must have an up-to-date calculated result.
     */
    public static function publishNotReady(): self
    {
        return new self('Publish only approved sheets whose results are calculated and up to date for every student.', 'grading.publish.not_ready');
    }

    public static function alreadyPublished(): self
    {
        return new self('These results are already published; withdraw the publication first.', 'grading.publish.already');
    }

    /** «مدة السماح بتعديل الدرجة» (DEC-077): the mark was first entered longer ago than teachers may change it. */
    public static function editTimeOver(): self
    {
        return new self('The time allowed to change this mark is over.', 'grading.edit_time_over');
    }

    public static function idempotencyKeyRequired(): self
    {
        return new self('An idempotency key is required.', 'grading.idempotency_key_required');
    }

    public static function idempotencyMismatch(): self
    {
        return new self('This request key was already used for a different request.', 'grading.idempotency_mismatch');
    }

    public static function invalidAmount(): self
    {
        return new self('The amount must be a non-zero number between -100 and 100.', 'grading.amount_invalid');
    }

    public static function reasonRequired(): self
    {
        return new self('A reason is required.', 'grading.reason_required');
    }

    public static function ownDecision(): self
    {
        return new self('The person who proposed it cannot decide it.', 'grading.own_decision');
    }

    public static function decisionNotAllowed(): self
    {
        return new self('This decision is not allowed from the current status.', 'grading.decision_invalid');
    }

    public static function invalidInput(): self
    {
        return new self('The request is not valid.', 'grading.input_invalid');
    }

    public static function notApproved(int $count): self
    {
        return new self("{$count} marks used by these results are not approved yet; approve their sheets first.", 'grading.results.not_approved');
    }

    public static function notFinal(): self
    {
        return new self('Only an approved or locked sheet can be corrected; edit the draft instead.', 'grading.sheet.not_final');
    }

    public static function templateNameTaken(): self
    {
        return new self('Another template of the school already has this name.', 'grading.template_name_taken');
    }

    public static function typeCodeTaken(): self
    {
        return new self('This type code is already used by the school.', 'grading.type_code_taken');
    }

    public static function typeNameTaken(): self
    {
        return new self('Another type of the school already has this name.', 'grading.type_name_taken');
    }
}
