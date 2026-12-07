<?php

namespace App\Application\Results\Contracts;

/**
 * «دخول الطلاب وعرض النتائج» (owner's request, 2026-12-07): each active student of the school-year with their sign-in
 * account (portal student scope), sign-ins, the last one and whether «تذكّرني» was ticked then, failed sign-ins since,
 * and how often they opened their published results — from the security audit. One query.
 */
interface StudentSignInReadPort
{
    /** The security-audit action of a web sign-in (written by `RecordSignInAudit`). */
    public const SIGN_IN_ACTION = 'auth.web.sign_in';

    /**
     * @return list<array{enrollment_id: int, name: string, code: ?string, class: string, section: string, has_account: bool, sign_ins: int, last_sign_in: ?string, remembered: bool, failed_since: int, views: int, last_view: ?string}>
     */
    public function students(int $schoolId, int $academicYearId): array;
}
