<?php

namespace App\Application\Portal\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\UnitOfWork;
use App\Application\Portal\Contracts\PortalDeviceStorePort;
use App\Application\Portal\Results\ForgetPortalDeviceResult;
use App\Domain\Portal\Services\PortalDeviceToken;

/** Signing out of a portal revokes this browser's device row (only when its validator matches: no one else's). */
final class ForgetPortalDeviceHandler implements CommandHandler
{
    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly PortalDeviceStorePort $devices,
    ) {}

    public function handle(Command $command): ForgetPortalDeviceResult
    {
        assert($command instanceof ForgetPortalDeviceCommand);
        $token = PortalDeviceToken::parse($command->cookie);
        $device = $token === null ? null : $this->devices->findOpen($command->schoolId, $command->kind, $token->selector);
        if ($token === null || $device === null || ! $token->matches($device['validator_hash'])) {
            return ForgetPortalDeviceResult::refused('portal.device_unknown');
        }
        $this->unitOfWork->transaction(fn () => $this->devices->revoke($command->schoolId, $device['id'], PortalDeviceStorePort::REVOKE_SIGNED_OUT));

        return ForgetPortalDeviceResult::opened($device['holder_id'], $device['id_code_id']);
    }
}
