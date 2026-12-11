<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CancelDeadlinesResult;
use App\Application\Committee\Results\CommitteeResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;

/** @implements CommandHandler<CancelDeadlinesCommand> */
final class CancelDeadlinesHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'CancelDeadlines')) !== null) {
            return $replay;
        }
        $ids = CommitteeWriter::ids($command->deadlineIds, 200);
        if ($ids === []) {
            return CancelDeadlinesResult::failure('committee.errors.selection_invalid');
        }

        return $this->writer->write((string) $command->idempotencyKey, 'CancelDeadlines', 'deadline_cancel', $command->schoolId, $command->actorId,
            fn (): array => [$ids, $this->writer->repo->cancelDeadlines($command->schoolId, $ids, $command->actorId)]);
    }
}
