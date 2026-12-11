<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\SaveDeadlineResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Domain\Committee\Services\CommitteeRules;

/**
 * A deadline covers a period, a subject, a class or a section (any left empty = all); after `closes_at` the teachers'
 * saves are refused (PD-016) unless the committee extends a teacher.
 *
 * @implements CommandHandler<SaveDeadlineCommand>
 */
final class SaveDeadlineHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'SaveDeadline')) !== null) {
            return $replay;
        }
        $opens = CommitteeWriter::moment($command->opensAt);
        $closes = CommitteeWriter::moment($command->closesAt);
        $submit = CommitteeWriter::moment($command->submitBy);
        if ($closes === null) {
            return SaveDeadlineResult::failure('committee.errors.window_invalid');
        }
        if (($error = CommitteeRules::deadlineError($command->title, $opens, $closes, $submit)) !== null) {
            return SaveDeadlineResult::failure($error);
        }
        if ($command->committeeId !== null && $this->writer->repo->committee($command->schoolId, $command->committeeId) === null) {
            return SaveDeadlineResult::failure('committee.errors.not_found');
        }
        if ($command->deadlineId !== null && $this->writer->repo->deadline($command->schoolId, $command->deadlineId) === null) {
            return SaveDeadlineResult::failure('committee.errors.deadline_not_found');
        }
        $fields = [
            'committee_id' => $command->committeeId,
            'title' => trim($command->title),
            'item_id' => $command->itemId,
            'subject_id' => $command->subjectId,
            'class_id' => $command->classId,
            'section_id' => $command->sectionId,
            'opens_at' => $opens?->format(DATE_ATOM),
            'closes_at' => $closes->format(DATE_ATOM),
            'submit_by' => $submit?->format(DATE_ATOM),
            'note' => trim((string) $command->note) === '' ? null : trim((string) $command->note),
            'updated_at' => (new \DateTimeImmutable)->format(DATE_ATOM),
        ];

        return $this->writer->write((string) $command->idempotencyKey, 'SaveDeadline', 'deadline', $command->schoolId, $command->actorId, function () use ($command, $fields): array {
            if ($command->deadlineId === null) {
                $id = $this->writer->repo->createDeadline($fields + ['school_id' => $command->schoolId, 'academic_year_id' => $command->academicYearId, 'status' => 1, 'created_by' => $command->actorId]);
            } else {
                $id = $command->deadlineId;
                $this->writer->repo->updateDeadline($command->schoolId, $id, $fields);
            }

            return [[$id], 1];
        });
    }
}
