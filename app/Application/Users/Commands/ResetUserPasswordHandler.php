<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\ResetUserPasswordResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\PasswordResets;
use App\Application\Users\Support\UsersWriter;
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
        private readonly UsersWriter $writer,
        private readonly UserAccountRepositoryInterface $users,
        private readonly PasswordResets $passwords,
        private readonly AccountSecurityPort $security,
    ) {}

    public function handle(Command $command): UsersResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, self::COMMAND_NAME, ResetUserPasswordResult::class)) !== null) {
            return $replay;
        }
        $ids = UsersWriter::ids($command->userIds);
        $error = $this->selectionError($ids, $command->password !== null)
            ?? ($this->users->allInSchool($ids, $command->schoolId) ? null : 'users.errors.not_found')
            ?? ($command->password === null ? null : AccountRules::passwordError($command->password));
        if ($error !== null) {
            return ResetUserPasswordResult::failure($error);
        }

        $secrets = $this->writer->write((string) $command->idempotencyKey, self::COMMAND_NAME, 'password', $command->actorId, fn (): array => [
            $this->passwords->reset($ids, $command->password, $command->mustChange, $command->actorId), $ids, ['user_ids' => $ids],
        ]);
        $this->security->forgetAccess($ids);

        return ResetUserPasswordResult::success($ids, $secrets);
    }

    /**
     * A given password is for one account only.
     *
     * @param  list<int>  $ids
     */
    private function selectionError(array $ids, bool $givenPassword): ?string
    {
        $invalid = $ids === [] || count($ids) > self::MAX_USERS || ($givenPassword && count($ids) !== 1);

        return $invalid ? 'users.errors.selection_invalid' : null;
    }
}
