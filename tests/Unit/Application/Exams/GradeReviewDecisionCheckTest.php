<?php

namespace Tests\Unit\Application\Exams;

use App\Application\Exams\Commands\DecideGradeReviewCommand;
use App\Application\Exams\Support\GradeReviewDecisionCheck;
use App\Domain\Exams\Exceptions\GradeReviewException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The input rules of a grade-review decision (moved out of DecideGradeReviewHandler for the complexity gate). */
final class GradeReviewDecisionCheckTest extends TestCase
{
    private static function command(string $decision = DecideGradeReviewCommand::ACCEPT, string $note = 'سبب', ?string $score = '75', bool $absent = false, ?int $reviewer = 7): DecideGradeReviewCommand
    {
        return new DecideGradeReviewCommand(1, 1, $decision, $note, $score, $absent, $reviewer, 'k');
    }

    private static function code(DecideGradeReviewCommand $command): ?string
    {
        try {
            GradeReviewDecisionCheck::assertWellFormed($command);

            return null;
        } catch (GradeReviewException $e) {
            return $e->errorCode();
        }
    }

    #[Test]
    public function a_well_formed_decision_passes(): void
    {
        $this->assertNull(self::code(self::command()));
        $this->assertNull(self::code(self::command(DecideGradeReviewCommand::REJECT, score: null)), 'a rejection needs no score');
        $this->assertNull(self::code(self::command(score: null, absent: true)), 'an absence needs no score');
    }

    #[Test]
    public function each_rule_is_checked_in_order(): void
    {
        $this->assertSame('grades.review.decision_invalid', self::code(self::command('maybe', note: '')));
        $this->assertSame('grades.review.note_required', self::code(self::command(note: '   ', score: null)));
        $this->assertSame('grades.review.new_score_required', self::code(self::command(score: null)));
        $this->assertSame('grades.review.new_score_required', self::code(self::command(score: '')));
        $this->assertSame('grades.review.conflict_of_interest', self::code(self::command(reviewer: null)));
    }
}
