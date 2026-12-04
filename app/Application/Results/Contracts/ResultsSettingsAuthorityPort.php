<?php

namespace App\Application\Results\Contracts;

/** Who may save the «النتائج» page settings (results.finalize in the request's school). */
interface ResultsSettingsAuthorityPort
{
    public function mayChange(int $userId, int $schoolId): bool;
}
