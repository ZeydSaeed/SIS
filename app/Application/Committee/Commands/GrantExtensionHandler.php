<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\GrantExtensionResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Domain\Committee\Services\CommitteeRules;

/** @implements CommandHandler<GrantExtensionCommand> */
final class GrantExtensionHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'GrantExtension')) !== null) {
            return $replay;
        }
        $deadline = $this->writer->repo->deadline($command->schoolId, $command->deadlineId);
        if ($deadline === null || $deadline['status'] !== 1) {
            return GrantExtensionResult::failure('committee.errors.deadline_not_found');
        }
        $until = CommitteeWriter::moment($command->until);
        if ($until === null) {
            return GrantExtensionResult::failure('committee.errors.extension_not_later');
        }
        if (($error = CommitteeRules::extensionError($until, $deadline['closes_at'], $command->reason)) !== null) {
            return GrantExtensionResult::failure($error);
        }
        $teachers = CommitteeWriter::ids($command->teacherIds, 200);
        if ($teachers === [] || ! $this->writer->repo->teachersInSchool($command->schoolId, $teachers)) {
            return GrantExtensionResult::failure('committee.errors.teacher_not_found');
        }

        return $this->writer->write((string) $command->idempotencyKey, 'GrantExtension', 'extension', $command->schoolId, $command->actorId, function () use ($command, $teachers, $until): array {
            $ids = [];
            foreach ($teachers as $teacherId) {
                $ids[] = $this->writer->repo->addExtension($command->schoolId, $command->deadlineId, $teacherId, $until->format(DATE_ATOM), trim($command->reason), $command->actorId);
            }

            return [$ids, count($ids)];
        });
    }
}
