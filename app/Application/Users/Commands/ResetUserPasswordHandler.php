<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\ResetUserPasswordResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\TemporaryPassword;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\Services\AccountRules;

/**
 * Sets a new password and signs the accounts out everywhere. The temporary passwords are returned once (never stored
 * in clear, never in the idempotency record: a replay answers «done» without them).
 *
 * @implements CommandHandler<ResetUserPasswordCommand>
 */
final class ResetUserPasswordHandler implements CommandHandler
{
    private const COMMAND_NAME = 'ResetUserPassword';

    public const MAX_USERS = 200;

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly UserAccountRepositoryInterface $users,
        private readonly AccountSecurityPort $security,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    public function handle(Command $command): UsersResult
    {
        $key = trim((string) $command->idempotencyKey);
        if ($key === '') {
            return ResetUserPasswordResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return ResetUserPasswordResult::replayed($cached['user_ids'] ?? []);
        }
        $ids = array_values(array_unique(array_map('intval', $command->userIds)));
        if ($ids === [] || count($ids) > self::MAX_USERS || ($command->password !== null && count($ids) !== 1)) {
            return ResetUserPasswordResult::failure('users.errors.selection_invalid');
        }
        if (! $this->users->allInSchool($ids, $command->schoolId)) {
            return ResetUserPasswordResult::failure('users.errors.not_found');
        }
        if ($command->password !== null && ($error = AccountRules::passwordError($command->password)) !== null) {
            return ResetUserPasswordResult::failure($error);
        }

        $secrets = [];
        $this->unitOfWork->transaction(function () use ($command, $ids, $key, &$secrets): void {
            foreach ($ids as $id) {
                $account = $this->users->find($id);
                if ($account === null) {
                    continue;
                }
                $password = $command->password ?? TemporaryPassword::make();
                $this->users->setPassword($id, $this->security->hash($password), $command->mustChange, $command->actorId);
                if ($id !== $command->actorId) {
                    $this->users->endSessions($id);
                }
                if ($command->password === null) {
                    $secrets[] = ['name' => $account['name'], 'username' => (string) ($account['username'] ?? $account['email'] ?? ''), 'password' => $password];
                }
            }
            $this->outbox->stage(new UserAccessChanged('password', $ids, $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['user_ids' => $ids]);
        });
        $this->security->forgetAccess($ids);

        return ResetUserPasswordResult::success($ids, $secrets);
    }
}
