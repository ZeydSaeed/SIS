<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Results\EndUserSessionsResult;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;

/**
 * Ends the accounts' sessions and API tokens (repeating it changes nothing — no idempotency key needed).
 *
 * @implements CommandHandler<EndUserSessionsCommand>
 */
final class EndUserSessionsHandler implements CommandHandler
{
    public const MAX_USERS = 500;

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly UserAccountRepositoryInterface $users,
        private readonly OutboxRepository $outbox,
    ) {}

    public function handle(Command $command): UsersResult
    {
        $ids = array_values(array_diff(array_unique(array_map('intval', $command->userIds)), [$command->actorId]));
        if ($ids === [] || count($ids) > self::MAX_USERS) {
            return EndUserSessionsResult::failure('users.errors.selection_invalid');
        }
        if (! $this->users->allInSchool($ids, $command->schoolId)) {
            return EndUserSessionsResult::failure('users.errors.not_found');
        }
        $this->unitOfWork->transaction(function () use ($command, $ids): void {
            foreach ($ids as $id) {
                $this->users->endSessions($id);
            }
            $this->outbox->stage(new UserAccessChanged('sessions', $ids, $command->actorId, new \DateTimeImmutable));
        });

        return EndUserSessionsResult::success($ids);
    }
}
