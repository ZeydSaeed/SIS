<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\SendNoticeResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Domain\Committee\Services\CommitteeRules;

/** @implements CommandHandler<SendNoticeCommand> */
final class SendNoticeHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'SendNotice')) !== null) {
            return $replay;
        }
        if (($error = CommitteeRules::noticeError($command->kind, $command->title, $command->body)) !== null) {
            return SendNoticeResult::failure($error);
        }
        $chosen = $command->teacherIds === null ? null : CommitteeWriter::ids($command->teacherIds, 1000);
        if ($chosen !== null && ($chosen === [] || ! $this->writer->repo->teachersInSchool($command->schoolId, $chosen))) {
            return SendNoticeResult::failure('committee.errors.teacher_not_found');
        }
        $audience = $this->writer->repo->noticeAudience($command->schoolId, $command->academicYearId, $chosen);
        if ($audience === []) {
            return SendNoticeResult::failure('committee.errors.no_audience');
        }
        if ($command->deadlineId !== null && $this->writer->repo->deadline($command->schoolId, $command->deadlineId) === null) {
            return SendNoticeResult::failure('committee.errors.deadline_not_found');
        }

        return $this->writer->write((string) $command->idempotencyKey, 'SendNotice', 'notice', $command->schoolId, $command->actorId, function () use ($command, $audience): array {
            $id = $this->writer->repo->createNotice([
                'school_id' => $command->schoolId,
                'academic_year_id' => $command->academicYearId,
                'committee_id' => $command->committeeId,
                'deadline_id' => $command->deadlineId,
                'kind' => $command->kind,
                'title' => trim($command->title),
                'body' => trim($command->body),
                'sent_by' => $command->actorId,
            ], $audience);

            return [[$id], count($audience)];
        });
    }
}
