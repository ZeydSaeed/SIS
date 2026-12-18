<?php

namespace App\Application\Portal\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\UnitOfWork;
use App\Application\Portal\Contracts\PortalDeviceStorePort;
use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Application\Portal\Contracts\PortalSettingsStorePort;
use App\Application\Portal\Results\OpenPortalWithCodeResult;
use App\Domain\Portal\Services\PortalCodeNormalizer;
use App\Domain\Portal\Services\PortalDeviceToken;
use App\Domain\Portal\ValueObjects\PortalScope;

/**
 * «البوابات الأكاديمية» (PD-038): the ID code alone opens the portal of its kind. A closed portal says so before any
 * code is checked; every other refusal is the same answer (`portal.unknown_code`), so the page never tells which
 * codes exist. When «تذكّر هذا الجهاز» is ticked and the school allows it, a device row is written (one transaction).
 */
final class OpenPortalWithCodeHandler implements CommandHandler
{
    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly PortalDirectoryPort $directory,
        private readonly PortalDeviceStorePort $devices,
        private readonly PortalSettingsStorePort $settings,
    ) {}

    public function handle(Command $command): OpenPortalWithCodeResult
    {
        assert($command instanceof OpenPortalWithCodeCommand);
        $settings = $this->settings->get($command->schoolId);
        if (! $settings->isOpen($command->kind)) {
            return OpenPortalWithCodeResult::refused('portal.closed');
        }
        $code = PortalCodeNormalizer::normalize($command->code);
        $holder = $code === null ? null : $this->directory->activeHolder($command->schoolId, $command->kind, $code);
        if ($holder === null || ! $this->admitted($command, $holder['holder_id'])) {
            return OpenPortalWithCodeResult::refused('portal.unknown_code');
        }
        if (! $command->remember || ! $settings->remembers() || ! $this->devices->isAvailable()) {
            $this->unitOfWork->transaction(fn () => $this->directory->recordVisit($command->schoolId, $holder['code_id']));

            return OpenPortalWithCodeResult::opened($holder['holder_id'], $holder['code_id']);
        }

        $token = PortalDeviceToken::issue();
        $this->unitOfWork->transaction(function () use ($command, $holder, $token, $settings): void {
            $this->directory->recordVisit($command->schoolId, $holder['code_id']);
            $this->devices->create(
                $command->schoolId,
                $command->kind,
                $holder['holder_id'],
                $holder['code_id'],
                $token->selector,
                $token->validatorHash(),
                $command->userAgent === null ? null : mb_substr($command->userAgent, 0, 255),
                new \DateTimeImmutable('+'.$settings->rememberDays.' days'),
            );
        });

        return OpenPortalWithCodeResult::opened($holder['holder_id'], $holder['code_id'], $token->cookieValue(), $settings->rememberDays);
    }

    /**
     * A link restricted to a group (PD-040) admits only holders placed in it this year — refused with the same answer
     * as an unknown code, so the page never tells which codes exist. The general link admits every holder (and the
     * committee desk only a member).
     */
    private function admitted(OpenPortalWithCodeCommand $command, int $holderId): bool
    {
        // DEC-088: the committee desk admits only an active member; PD-040: a restricted link only its group's holders.
        return $this->directory->admits($command->schoolId, $command->kind, $holderId)
            && $this->directory->holderInScopeNow($command->schoolId, $command->kind, $holderId, $command->scope ?? PortalScope::none());
    }
}
