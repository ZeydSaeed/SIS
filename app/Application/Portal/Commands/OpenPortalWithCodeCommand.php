<?php

namespace App\Application\Portal\Commands;

use App\Application\Contracts\Command;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Domain\Portal\ValueObjects\PortalScope;

/**
 * «البوابات الأكاديمية»: open a portal with the ID code as typed; `remember` = «تذكّر هذا الجهاز» ticked; `scope` = the
 * link's group (PD-040; null = the school's general link).
 */
final readonly class OpenPortalWithCodeCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public PortalKind $kind,
        public string $code,
        public bool $remember,
        public ?string $userAgent,
        public ?PortalScope $scope = null,
    ) {}
}
