<?php

namespace App\Application\Portal\Contracts;

use App\Domain\Portal\ValueObjects\PortalSettings;

/** A school's «البوابات الأكاديمية» settings (organization.page_settings, key `portals`). Defaults when none is saved. */
interface PortalSettingsStorePort
{
    public function get(int $schoolId): PortalSettings;

    /** Replaces the school's settings; returns the row's new version. */
    public function put(int $schoolId, PortalSettings $settings, int $actorUserId): int;
}
