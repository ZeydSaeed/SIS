<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\AddCommitteeMembersResult;
use App\Application\Committee\Results\CommitteeResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Domain\Committee\Services\CommitteeRules;

/**
 * Adds members to an active committee; a teacher already in it is skipped (one role in force per person).
 *
 * @implements CommandHandler<AddCommitteeMembersCommand>
 */
final class AddCommitteeMembersHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'AddCommitteeMembers')) !== null) {
            return $replay;
        }
        $committee = $this->writer->repo->committee($command->schoolId, $command->committeeId);
        if ($committee === null || $committee['status'] !== 1) {
            return AddCommitteeMembersResult::failure('committee.errors.not_found');
        }
        $teachers = CommitteeWriter::ids($command->teacherIds, 100);
        if ($teachers === [] || ! in_array($command->role, CommitteeRules::ROLES, true)) {
            return AddCommitteeMembersResult::failure('committee.errors.selection_invalid');
        }
        if (! $this->writer->repo->teachersInSchool($command->schoolId, $teachers)) {
            return AddCommitteeMembersResult::failure('committee.errors.teacher_not_found');
        }
        $new = array_values(array_diff($teachers, $this->writer->repo->activeMemberTeachers($command->committeeId)));
        if ($new === []) {
            return AddCommitteeMembersResult::failure('committee.errors.already_members');
        }
        $today = (new \DateTimeImmutable)->format('Y-m-d');

        return $this->writer->write((string) $command->idempotencyKey, 'AddCommitteeMembers', 'members', $command->schoolId, $command->actorId, function () use ($command, $new, $today): array {
            foreach ($new as $teacherId) {
                $this->writer->repo->addMember($command->schoolId, $command->committeeId, $teacherId, $command->role, $today, $command->actorId);
            }

            return [[$command->committeeId], count($new)];
        });
    }
}
