<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\SaveUserAccountResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\AccountEdits;
use App\Application\Users\Support\UsersWriter;

/**
 * Creates or edits an account. Every field is checked before anything is written; all or nothing.
 *
 * @implements CommandHandler<SaveUserAccountCommand>
 */
final class SaveUserAccountHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SaveUserAccount';

    public function __construct(
        private readonly UsersWriter $writer,
        private readonly AccountEdits $edits,
        private readonly AccountSecurityPort $security,
    ) {}

    public function handle(Command $command): UsersResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, self::COMMAND_NAME, SaveUserAccountResult::class, 'user_id')) !== null) {
            return $replay;
        }
        $fields = AccountEdits::fields($command);
        $roleIds = UsersWriter::ids($command->roleIds);
        if (($error = $this->edits->error($command, $fields, $roleIds)) !== null) {
            return SaveUserAccountResult::failure($error);
        }

        $kind = $command->userId === null ? 'created' : 'updated';
        $userId = $this->writer->write((string) $command->idempotencyKey, self::COMMAND_NAME, $kind, $command->actorId, function () use ($command, $fields, $roleIds): array {
            $userId = $this->edits->save($command, $fields, $roleIds);

            return [$userId, [$userId], ['user_id' => $userId]];
        });
        $this->security->forgetAccess([$userId]);

        return SaveUserAccountResult::success([$userId]);
    }
}
