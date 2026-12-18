<?php

namespace App\Application\Portal\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\UnitOfWork;
use App\Application\Portal\Contracts\PortalDeviceStorePort;
use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Application\Portal\Contracts\PortalSettingsStorePort;
use App\Application\Portal\Results\ResumePortalDeviceResult;
use App\Domain\Portal\Services\PortalDeviceToken;

/**
 * «تذكّر هذا الجهاز» (PD-038): a remembered browser opens the portal without the code while its row is open, unexpired,
 * the school still allows the option and the portal, and the code that opened it is still the holder's active code.
 * The validator is rotated on every use; a wrong validator revokes the row (a copied cookie works at most once).
 */
final class ResumePortalDeviceHandler implements CommandHandler
{
    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly PortalDirectoryPort $directory,
        private readonly PortalDeviceStorePort $devices,
        private readonly PortalSettingsStorePort $settings,
    ) {}

    public function handle(Command $command): ResumePortalDeviceResult
    {
        assert($command instanceof ResumePortalDeviceCommand);
        $token = PortalDeviceToken::parse($command->cookie);
        if ($token === null) {
            return ResumePortalDeviceResult::refused('portal.device_unknown');
        }
        $settings = $this->settings->get($command->schoolId);
        if (! $settings->isOpen($command->kind)) {
            return ResumePortalDeviceResult::refused('portal.closed');
        }
        $device = $this->devices->findOpen($command->schoolId, $command->kind, $token->selector);
        if ($device === null) {
            return ResumePortalDeviceResult::refused('portal.device_unknown');
        }

        $reason = match (true) {
            ! $token->matches($device['validator_hash']) => PortalDeviceStorePort::REVOKE_TOKEN_MISMATCH,
            new \DateTimeImmutable($device['expires_at']) <= new \DateTimeImmutable, ! $settings->remembers() => PortalDeviceStorePort::REVOKE_EXPIRED,
            ! $this->directory->isActiveCode($command->schoolId, $command->kind, $device['id_code_id'], $device['holder_id']) => PortalDeviceStorePort::REVOKE_CODE_CHANGED,
            default => null,
        };
        if ($reason !== null) {
            $this->unitOfWork->transaction(fn () => $this->devices->revoke($command->schoolId, $device['id'], $reason));

            return ResumePortalDeviceResult::refused($reason === PortalDeviceStorePort::REVOKE_CODE_CHANGED ? 'portal.code_changed' : 'portal.device_unknown');
        }

        $next = $token->withNewValidator();
        $this->unitOfWork->transaction(function () use ($command, $device, $next): void {
            $this->devices->rotate($command->schoolId, $device['id'], $next->validatorHash());
            $this->directory->recordVisit($command->schoolId, $device['id_code_id']);
        });
        $daysLeft = max(1, (int) ceil(((new \DateTimeImmutable($device['expires_at']))->getTimestamp() - time()) / 86400));

        return ResumePortalDeviceResult::opened($device['holder_id'], $device['id_code_id'], $next->cookieValue(), $daysLeft);
    }
}
