<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\SetCommitteesStatusResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;

/** @implements CommandHandler<SetCommitteesStatusCommand> */
final class SetCommitteesStatusHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'SetCommitteesStatus')) !== null) {
            return $replay;
        }
        $ids = CommitteeWriter::ids($command->committeeIds, 100);
        if ($ids === [] || ! in_array($command->status, [1, 2], true)) {
            return SetCommitteesStatusResult::failure('committee.errors.selection_invalid');
        }

        return $this->writer->write((string) $command->idempotencyKey, 'SetCommitteesStatus', 'committee_status', $command->schoolId, $command->actorId,
            fn (): array => [$ids, $this->writer->repo->setCommitteesStatus($command->schoolId, $ids, $command->status)]);
    }
}
