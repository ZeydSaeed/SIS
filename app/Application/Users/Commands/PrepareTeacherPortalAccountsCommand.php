<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/**
 * «تجهيز المدرسين للإدخال» (DEC-086): every coded teacher of the school without a linked account gets the internal
 * account the code portal enters marks with — active, role «مدرس البوابة», a random password no one knows.
 */
final readonly class PrepareTeacherPortalAccountsCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public ?string $idempotencyKey,
    ) {}
}
