<?php

namespace App\Application\Results\Queries;

use App\Application\Results\Contracts\StudentSignInReadPort;

/**
 * «دخول الطلاب وعرض النتائج» (owner's request, 2026-12-07): each student's sign-in state and the year's figures.
 * The ID state (owner's choice): «محفوظ» = the last sign-in ticked «تذكّرني على هذا الجهاز»; «نُسي» = failed sign-ins
 * of the account since its last success; «لم يُحفظ» = signed in without it; «لم يدخل» = an account never used;
 * «بلا حساب» = no sign-in account yet.
 */
final class GetStudentSignInsHandler
{
    public const STATES = ['saved', 'forgotten', 'not_saved', 'never', 'none'];

    public function __construct(private readonly StudentSignInReadPort $reads) {}

    /**
     * @return array{students: list<array<string, mixed>>, summary: array{students: int, accounts: int, signed_in: int, viewed: int, saved: int, forgotten: int}}
     */
    public function handle(int $schoolId, int $academicYearId): array
    {
        $students = array_map(static fn (array $s): array => $s + ['state' => self::state($s)], $this->reads->students($schoolId, $academicYearId));
        $count = static fn (callable $test): int => count(array_filter($students, $test));

        return [
            'students' => $students,
            'summary' => [
                'students' => count($students),
                'accounts' => $count(static fn (array $s): bool => $s['has_account']),
                'signed_in' => $count(static fn (array $s): bool => $s['sign_ins'] > 0),
                'viewed' => $count(static fn (array $s): bool => $s['views'] > 0),
                'saved' => $count(static fn (array $s): bool => $s['state'] === 'saved'),
                'forgotten' => $count(static fn (array $s): bool => $s['state'] === 'forgotten'),
            ],
        ];
    }

    /** @param  array{has_account: bool, sign_ins: int, remembered: bool, failed_since: int}  $s */
    private static function state(array $s): string
    {
        return match (true) {
            ! $s['has_account'] => 'none',
            $s['failed_since'] > 0 => 'forgotten',
            $s['sign_ins'] === 0 => 'never',
            $s['remembered'] => 'saved',
            default => 'not_saved',
        };
    }
}
