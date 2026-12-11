<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\MarkNoticesReadResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Domain\Committee\Repositories\CommitteeRepositoryInterface;

/**
 * A teacher reads their own notices (only theirs; reading twice changes nothing).
 *
 * @implements CommandHandler<MarkNoticesReadCommand>
 */
final class MarkNoticesReadHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeRepositoryInterface $repo) {}

    public function handle(Command $command): CommitteeResult
    {
        $teacherId = $this->repo->teacherOfUser($command->actorId);
        $ids = CommitteeWriter::ids($command->noticeIds, 500);
        if ($teacherId === null || $ids === []) {
            return MarkNoticesReadResult::failure('committee.errors.selection_invalid');
        }

        return MarkNoticesReadResult::success($ids, $this->repo->markRead($command->schoolId, $teacherId, $ids));
    }
}
