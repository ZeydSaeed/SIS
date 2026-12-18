<?php

namespace App\Application\Portal\Commands;

use App\Application\Contracts\Command;

/** «البوابات الأكاديمية» › الإعدادات: who may open their page, the remember-device days and the wrong-code limits. */
final readonly class SavePortalSettingsCommand implements Command
{
    /** @param  array<string, mixed>  $settings */
    public function __construct(
        public int $schoolId,
        public array $settings,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
