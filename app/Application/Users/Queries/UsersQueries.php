<?php

namespace App\Application\Users\Queries;

use App\Application\Users\Contracts\UsersReadPort;

/** The read side of «المستخدمون والصلاحيات» (one place for the pages' data; the controllers only pass it on). */
final class UsersQueries
{
    public const PER_PAGE_MAX = 100;

    public function __construct(private readonly UsersReadPort $reads) {}

    public function reads(): UsersReadPort
    {
        return $this->reads;
    }

    public static function perPage(?int $requested, int $default = 25): int
    {
        return max(5, min(self::PER_PAGE_MAX, $requested ?? $default));
    }
}
