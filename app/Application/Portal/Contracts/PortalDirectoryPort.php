<?php

namespace App\Application\Portal\Contracts;

use App\Domain\Portal\ValueObjects\PortalKind;
use App\Domain\Portal\ValueObjects\PortalScope;

/**
 * «البوابات الأكاديمية» (PD-038): what the portals read — the school named by the link, the holder of an active ID code
 * of the portal's kind, whether a code is still the active one, and the little a portal page shows about its holder.
 * Every read except the school's runs under the school's row-level security.
 */
interface PortalDirectoryPort
{
    /** An active school by its code (as written in the link, any case). @return array{id: int, code: string, name: string}|null */
    public function schoolByCode(string $schoolCode): ?array;

    /** The school of the staff page (its code builds the links). @return array{id: int, code: string, name: string}|null */
    public function school(int $schoolId): ?array;

    /**
     * The holder of `code` when it is the active, unexpired code of an active holder of this kind.
     *
     * @return array{code_id: int, holder_id: int}|null
     */
    public function activeHolder(int $schoolId, PortalKind $kind, string $code): ?array;

    /** True while the code row is still the holder's active code (not replaced, revoked or past its date). */
    public function isActiveCode(int $schoolId, PortalKind $kind, int $codeId, int $holderId): bool;

    /**
     * What the portal page shows: name, code, and the current year's placement (student) or teaching (teacher).
     *
     * @return array{name: string, code: string, school: string, year: ?string, lines: list<array{label: string, value: string}>}|null
     */
    public function profile(int $schoolId, PortalKind $kind, int $holderId): ?array;

    /** The links page: holders with an active code, per kind slug. @return array<string, int> */
    public function activeCodeCounts(int $schoolId): array;

    /** The current academic year's id (the portals work in it), or null when none is current. */
    public function currentYearId(): ?int;

    /**
     * The teacher's linked account when it is active — the internal account the code portal enters marks with
     * (DEC-086); null = the teacher is not prepared for entry yet.
     */
    public function teacherAccountId(int $schoolId, int $teacherId): ?int;

    /** The links page: coded teachers, and those prepared for entry (an active linked account). @return array{coded: int, ready: int} */
    public function teacherReadiness(int $schoolId): array;

    /**
     * DEC-088: the teacher's memberships in force today in the year's active committees — committee, kind, role.
     *
     * @return list<array{member_id: int, committee_id: int, committee: string, kind: int, role: int}>
     */
    public function committeeMemberships(int $schoolId, int $teacherId, int $yearId): array;

    /** Whether the holder may be in this portal now: always, except the committee desk (an active member only). */
    public function admits(int $schoolId, PortalKind $kind, int $holderId): bool;

    /** The links page: the teachers who are active members of the year's active committees. */
    public function committeeMemberCount(int $schoolId, int $yearId): int;

    /** Subjects' names by id (DEC-087: the subjects a teacher may read). @param list<int> $ids @return list<array{id: int, name: string}> */
    public function subjectNames(array $ids): array;

    /**
     * A link restricted to a group (PD-040): whether the holder is placed in it this year — a student by an active
     * enrollment, a teacher by an active teaching assignment there (a class-wide assignment covers its sections).
     */
    public function holderInScope(int $schoolId, PortalKind $kind, int $holderId, PortalScope $scope, int $yearId): bool;

    /** The same in the current year: an empty scope admits everyone; no current year admits no restricted link. */
    public function holderInScopeNow(int $schoolId, PortalKind $kind, int $holderId, PortalScope $scope): bool;

    /** The group's name as the sign-in page shows it («الصناعي · التكييف · الأول A»), or null when empty/unknown. */
    public function scopeLabel(int $schoolId, PortalScope $scope): ?string;

    /** Stamps the code's first and last portal visit (PD-040 «دخل / لم يدخل»). */
    public function recordVisit(int $schoolId, int $codeId): void;

    /**
     * The links page's placement filters of the year: branches, specializations, classes, sections (each with its parents,
     * so the page narrows them as they are chosen).
     *
     * @return array{branches: list<array<string, mixed>>, departments: list<array<string, mixed>>, classes: list<array<string, mixed>>, sections: list<array<string, mixed>>}
     */
    public function linkFilters(int $schoolId, int $yearId): array;

    /**
     * One page of the portal's holders under the filters — placement (`scope`), `code` (active|none|ended), `signed`
     * (yes|no), `device` (yes|no) and, for teachers, `ready` (yes|no) — plus the total. Server-side, bounded.
     *
     * @param  array{scope: PortalScope, code?: string, signed?: string, device?: string, ready?: string}  $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function people(int $schoolId, PortalKind $kind, int $yearId, array $filters, int $page, int $perPage): array;
}
