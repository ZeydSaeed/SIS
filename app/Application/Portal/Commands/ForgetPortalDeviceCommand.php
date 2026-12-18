<?php

namespace App\Application\Portal\Commands;

use App\Application\Contracts\Command;
use App\Domain\Portal\ValueObjects\PortalKind;

/** «خروج» from a portal: the browser's remembered device (if any) is revoked, so the next visit asks for the code. */
final readonly class ForgetPortalDeviceCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public PortalKind $kind,
        public ?string $cookie,
    ) {}
}
