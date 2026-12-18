<?php

namespace App\Domain\Committee\Services;

/**
 * DEC-088 — what a committee member may do on the committee desk, by their role(s) in the committees they belong to
 * today (the union when several): the chair everything; the rapporteur notices and minutes; the auditor and the member
 * auditing. Everyone monitors.
 */
final class CommitteeDeskAbilities
{
    public const MONITOR = 'monitor';

    public const AUDIT = 'audit';

    public const DECIDE = 'decide';

    public const NOTIFY = 'notify';

    public const EXTEND = 'extend';

    public const MINUTES = 'minutes';

    private const BY_ROLE = [
        1 => [self::MONITOR, self::AUDIT, self::DECIDE, self::NOTIFY, self::EXTEND, self::MINUTES],
        2 => [self::MONITOR, self::NOTIFY, self::MINUTES],
        3 => [self::MONITOR, self::AUDIT],
        4 => [self::MONITOR, self::AUDIT],
    ];

    /**
     * @param  list<int>  $roles
     * @return list<string>
     */
    public static function for(array $roles): array
    {
        $out = [];
        foreach ($roles as $role) {
            foreach (self::BY_ROLE[$role] ?? [] as $ability) {
                $out[$ability] = true;
            }
        }

        return array_keys($out);
    }
}
