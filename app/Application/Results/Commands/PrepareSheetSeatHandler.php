<?php

namespace App\Application\Results\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Exams\Commands\CreateExamCommand;
use App\Application\Exams\Commands\CreateExamEnrollmentCommand;
use App\Application\Exams\Commands\CreateExamEnrollmentHandler;
use App\Application\Exams\Commands\CreateExamHandler;
use App\Application\Exams\Commands\CreateExamSessionCommand;
use App\Application\Exams\Commands\CreateExamSessionHandler;
use App\Application\Exams\Commands\OpenExamSessionCommand;
use App\Application\Exams\Commands\OpenExamSessionHandler;
use App\Application\Results\Contracts\ResultsSheetMarksReadRepositoryInterface;
use App\Application\Results\Results\PrepareSheetSeatResult;
use App\Domain\Exams\ValueObjects\ExamSessionStatus;
use App\Domain\Shared\Exceptions\SisDomainException;

/**
 * Direct mark entry on the «النتائج» sheet (owner's decision, 2026-11-30, DEC-061): the user picks a term and a mark
 * type, never an exam. The official ledger stays the one source, so the seat the mark needs is prepared here — only
 * what is missing, each step through its own exam administration command (permission, guards, idempotency, outbox):
 * the term's exam of that type (named «النوع — الفصل», the term's dates), the subject's session (opened, so a mark
 * may be entered) and the student's seat. Returns the seat id; the mark itself is entered by EnterStudentGrade.
 */
final class PrepareSheetSeatHandler implements CommandHandler
{
    public function __construct(
        private readonly ResultsSheetMarksReadRepositoryInterface $read,
        private readonly CreateExamHandler $createExam,
        private readonly CreateExamSessionHandler $createSession,
        private readonly OpenExamSessionHandler $openSession,
        private readonly CreateExamEnrollmentHandler $createSeat,
    ) {}

    public function handle(Command $command): PrepareSheetSeatResult
    {
        assert($command instanceof PrepareSheetSeatCommand);

        [$term, $type] = $this->termAndType($command);

        $key = $command->idempotencyKey;
        $examId = $this->read->examFor($command->schoolId, $command->academicYearId, $command->termId, $command->examTypeId);
        if ($examId === null) {
            $examId = (int) $this->createExam->handle(new CreateExamCommand(
                schoolId: $command->schoolId,
                academicYearId: $command->academicYearId,
                termId: $command->termId,
                examTypeId: $command->examTypeId,
                name: $type['name'].' — '.$term['name'],
                startDate: $term['start_date'],
                endDate: $term['end_date'],
                actorUserId: $command->actorUserId,
                idempotencyKey: $key.':exam',
            ))->examId;
        }

        $slot = $this->read->slot($command->schoolId, $examId, $command->subjectId, $command->enrollmentId);
        $sessionId = $slot['session_id'];
        $sessionStatus = $slot['session_status'];
        if ($sessionId === null) {
            $sessionId = (int) $this->createSession->handle(new CreateExamSessionCommand(
                schoolId: $command->schoolId,
                examId: $examId,
                subjectId: $command->subjectId,
                sessionDate: $term['start_date'],
                startTime: '08:00',
                endTime: '09:00',
                actorUserId: $command->actorUserId,
                idempotencyKey: $key.':session',
            ))->examSessionId;
            $sessionStatus = ExamSessionStatus::Scheduled->value;
        }
        if ($sessionStatus === ExamSessionStatus::Scheduled->value) {
            $this->openSession->handle(new OpenExamSessionCommand(
                schoolId: $command->schoolId,
                examSessionId: $sessionId,
                actorUserId: $command->actorUserId,
                idempotencyKey: $key.':open',
            ));
        }

        if ($slot['seat_id'] !== null) {
            return PrepareSheetSeatResult::success($slot['seat_id'], $examId);
        }

        $seatId = (int) $this->createSeat->handle(new CreateExamEnrollmentCommand(
            schoolId: $command->schoolId,
            examSessionId: $sessionId,
            enrollmentId: $command->enrollmentId,
            actorUserId: $command->actorUserId,
            idempotencyKey: $key.':seat',
        ))->examEnrollmentId;

        return PrepareSheetSeatResult::success($seatId, $examId);
    }

    /**
     * The command's term (of its year) and mark type (of its school), or `results.sheet.term_or_type_missing`.
     *
     * @return array{0: array{id: int, name: string, start_date: string, end_date: string}, 1: array{id: int, name: string}}
     */
    private function termAndType(PrepareSheetSeatCommand $command): array
    {
        $term = array_values(array_filter(
            $this->read->terms($command->academicYearId),
            static fn (array $row): bool => $row['id'] === $command->termId,
        ))[0] ?? null;
        $type = array_values(array_filter(
            $this->read->examTypes($command->schoolId),
            static fn (array $row): bool => $row['id'] === $command->examTypeId,
        ))[0] ?? null;
        if ($term === null || $type === null) {
            throw SisDomainException::withCode('results.sheet.term_or_type_missing');
        }

        return [$term, $type];
    }
}
