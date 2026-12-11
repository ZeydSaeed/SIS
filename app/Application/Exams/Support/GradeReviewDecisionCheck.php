<?php

namespace App\Application\Exams\Support;

use App\Application\Exams\Commands\DecideGradeReviewCommand;
use App\Domain\Exams\Exceptions\GradeReviewException;

/**
 * A grade-review decision is well formed before anything is locked: accept or reject, a note, a new score when an
 * accepted review does not mark the student absent, and a known reviewer.
 */
final class GradeReviewDecisionCheck
{
    public static function assertWellFormed(DecideGradeReviewCommand $command): void
    {
        if (! in_array($command->decision, [DecideGradeReviewCommand::ACCEPT, DecideGradeReviewCommand::REJECT], true)) {
            throw GradeReviewException::decisionInvalid($command->decision);
        }
        if (trim($command->note) === '') {
            throw GradeReviewException::noteRequired();
        }
        if ($command->decision === DecideGradeReviewCommand::ACCEPT && ! $command->isAbsent && ($command->newScore === null || $command->newScore === '')) {
            throw GradeReviewException::newScoreRequired();
        }
        if ($command->reviewerId === null) {
            throw GradeReviewException::conflictOfInterest();
        }
    }
}
