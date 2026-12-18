<?php

namespace App\Application\Portal\Commands;

use App\Application\Contracts\Command;
use App\Domain\Portal\ValueObjects\PortalKind;

/** «تذكّر هذا الجهاز»: open the portal from the cookie this browser kept (`selector.validator`). */
final readonly class ResumePortalDeviceCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public PortalKind $kind,
        public string $cookie,
    ) {}
}
