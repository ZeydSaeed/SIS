<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Committee\Results\RevokeExtensionsResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;

/** @implements CommandHandler<RevokeExtensionsCommand> */
final class RevokeExtensionsHandler implements CommandHandler
{
    public function __construct(private readonly CommitteeWriter $writer) {}

    public function handle(Command $command): CommitteeResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, 'RevokeExtensions')) !== null) {
            return $replay;
        }
        $ids = CommitteeWriter::ids($command->extensionIds, 200);
        if ($ids === []) {
            return RevokeExtensionsResult::failure('committee.errors.selection_invalid');
        }

        return $this->writer->write((string) $command->idempotencyKey, 'RevokeExtensions', 'extension_revoke', $command->schoolId, $command->actorId,
            fn (): array => [$ids, $this->writer->repo->revokeExtensions($command->schoolId, $ids, $command->actorId)]);
    }
}
