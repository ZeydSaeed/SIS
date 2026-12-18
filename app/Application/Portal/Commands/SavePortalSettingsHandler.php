<?php

namespace App\Application\Portal\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Portal\Contracts\PortalSettingsStorePort;
use App\Application\Portal\Results\SavePortalSettingsResult;
use App\Domain\Portal\Events\PortalSettingsChanged;
use App\Domain\Portal\ValueObjects\PortalSettings;

/**
 * «البوابات الأكاديمية» › الإعدادات (PD-038): replaces the school's settings in one transaction — clamped to their
 * ranges by PortalSettings, idempotent (a retried request returns the first version), outbox event staged inside it.
 * The controller has checked `idcodes.portals` before calling.
 */
final class SavePortalSettingsHandler implements CommandHandler
{
    private const COMMAND_NAME = 'Portal.SaveSettings';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly OutboxRepository $outbox,
        private readonly PortalSettingsStorePort $store,
    ) {}

    public function handle(Command $command): SavePortalSettingsResult
    {
        assert($command instanceof SavePortalSettingsCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            return SavePortalSettingsResult::failure('portal.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SavePortalSettingsResult::success((int) ($cached['version'] ?? 0), true);
        }
        $settings = PortalSettings::fromArray($command->settings);

        return $this->unitOfWork->transaction(function () use ($command, $key, $settings): SavePortalSettingsResult {
            $version = $this->store->put($command->schoolId, $settings, $command->actorUserId);
            $this->outbox->stage(new PortalSettingsChanged($command->schoolId, $version, $command->actorUserId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['version' => $version]);

            return SavePortalSettingsResult::success($version);
        });
    }
}
