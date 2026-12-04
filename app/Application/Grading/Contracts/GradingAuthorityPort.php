<?php

namespace App\Application\Grading\Contracts;

use App\Domain\Grading\ValueObjects\GradingAbility;

/** Server-side authorization of «نظام الدرجات» (existing permissions, school scope, school context). */
interface GradingAuthorityPort
{
    /** The command's school must be the request's school context and one the user may act in. */
    public function assertSchool(int $userId, int $schoolId): void;

    public function allows(int $userId, int $schoolId, GradingAbility $ability): bool;

    /** @return array<string, bool> ability value → allowed */
    public function abilities(int $userId, int $schoolId): array;
}
