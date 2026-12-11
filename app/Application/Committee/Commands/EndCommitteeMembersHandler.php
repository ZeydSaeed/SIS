<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\EndCommitteeMembersResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;

/** @implements CommandHandler<EndCommitteeMembersCommand> */
final class EndCommitteeMembersHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'EndCommitteeMembers')) !== null) {
            return $replay;
        }
        $ids = CommitteeWriter::ids($command->memberIds, 100);
        if ($ids === [] || $this->writer->repo->committee($command->schoolId, $command->committeeId) === null) {
            return EndCommitteeMembersResult::failure('committee.errors.selection_invalid');
        }
        $yesterday = (new \DateTimeImmutable('-1 day'))->format('Y-m-d');

        return $this->writer->write((string) $command->idempotencyKey, 'EndCommitteeMembers', 'members_end', $command->schoolId, $command->actorId,
            fn (): array => [[$command->committeeId], $this->writer->repo->endMembers($command->schoolId, $command->committeeId, $ids, $yesterday, $command->actorId)]);
    }
}
