<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Users\Results\SaveRoleResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\RoleEdits;
use App\Application\Users\Support\UsersWriter;

/**
 * Creates a role (its code made from a random suffix) or renames one; the administrator role keeps its name.
 *
 * @implements CommandHandler<SaveRoleCommand>
 */
final class SaveRoleHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SaveRole';

    public function __construct(
        private readonly UsersWriter $writer,
        private readonly RoleEdits $edits,
    ) {}

    public function handle(Command $command): UsersResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, self::COMMAND_NAME, SaveRoleResult::class, 'role_id')) !== null) {
            return $replay;
        }
        $name = trim($command->name);
        $description = trim((string) $command->description);
        $copyFrom = $command->roleId === null ? $command->copyFromRoleId : null;
        if (($error = $this->edits->error($command->roleId, $name, $description, $copyFrom)) !== null) {
            return SaveRoleResult::failure($error);
        }

        $roleId = $this->writer->write((string) $command->idempotencyKey, self::COMMAND_NAME, 'role', $command->actorId, function () use ($command, $name, $description, $copyFrom): array {
            $roleId = $this->edits->save($command->roleId, $name, $description, $copyFrom);

            return [$roleId, [$roleId], ['role_id' => $roleId]];
        });

        return SaveRoleResult::success([$roleId]);
    }
}
