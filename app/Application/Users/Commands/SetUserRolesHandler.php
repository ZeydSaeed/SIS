<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\SetUserRolesResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\RoleAssignments;
use App\Application\Users\Support\UsersWriter;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;

/**
 * Gives and ends roles in the school. A role already held is not given twice; ending sets yesterday as the last day,
 * so the role stops at once. The administrator role is never taken from oneself nor from the last administrator.
 *
 * @implements CommandHandler<SetUserRolesCommand>
 */
final class SetUserRolesHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SetUserRoles';

    public const MAX_USERS = 500;

    public function __construct(
        private readonly UsersWriter $writer,
        private readonly UserAccountRepositoryInterface $users,
        private readonly RoleAssignments $assignments,
        private readonly AccountSecurityPort $security,
    ) {}

    public function handle(Command $command): UsersResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, self::COMMAND_NAME, SetUserRolesResult::class)) !== null) {
            return $replay;
        }
        $ids = UsersWriter::ids($command->userIds);
        $add = UsersWriter::ids($command->addRoleIds);
        $remove = array_values(array_diff(UsersWriter::ids($command->removeRoleIds), $add));
        $error = $this->selectionError($ids, $add, $remove)
            ?? ($this->users->allInSchool($ids, $command->schoolId) ? null : 'users.errors.not_found')
            ?? $this->assignments->unusableRoleError($add)
            ?? $this->assignments->adminRemovalError($command->actorId, $ids, $remove);
        if ($error !== null) {
            return SetUserRolesResult::failure($error);
        }

        $changed = $this->writer->write((string) $command->idempotencyKey, self::COMMAND_NAME, 'roles', $command->actorId, fn (): array => [
            $this->assignments->apply($command->schoolId, $ids, $add, $remove, $command->actorId), $ids, ['user_ids' => $ids],
        ]);
        $this->security->forgetAccess($ids);

        return SetUserRolesResult::success($ids, [], false, $changed);
    }

    /**
     * @param  list<int>  $ids
     * @param  list<int>  $add
     * @param  list<int>  $remove
     */
    private function selectionError(array $ids, array $add, array $remove): ?string
    {
        $invalid = $ids === [] || count($ids) > self::MAX_USERS || ($add === [] && $remove === []);

        return $invalid ? 'users.errors.selection_invalid' : null;
    }
}
