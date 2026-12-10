<?php

namespace App\Domain\Committee\Repositories;

/** The writes of «اللجنة الامتحانية» and the checks they need (every row of the school; RLS applies). */
interface CommitteeRepositoryInterface
{
    /** @return array{id: int, academic_year_id: int, status: int}|null */
    public function committee(int $schoolId, int $committeeId): ?array;

    /** @param  array<string, mixed>  $fields */
    public function createCommittee(array $fields): int;

    /** @param  array<string, mixed>  $fields */
    public function updateCommittee(int $schoolId, int $committeeId, array $fields): void;

    /** @param  list<int>  $ids */
    public function setCommitteesStatus(int $schoolId, array $ids, int $status): int;

    /** @param  list<int>  $teacherIds */
    public function teachersInSchool(int $schoolId, array $teacherIds): bool;

    /** @return list<int> the teachers holding a role in force in the committee */
    public function activeMemberTeachers(int $committeeId): array;

    public function addMember(int $schoolId, int $committeeId, int $teacherId, int $role, string $from, int $actorId): void;

    /**
     * Ends members' roles yesterday (kept with the date).
     *
     * @param  list<int>  $memberIds
     */
    public function endMembers(int $schoolId, int $committeeId, array $memberIds, string $to, int $actorId): int;

    /** @return array{id: int, academic_year_id: int, closes_at: \DateTimeImmutable, status: int}|null */
    public function deadline(int $schoolId, int $deadlineId): ?array;

    /** @param  array<string, mixed>  $fields */
    public function createDeadline(array $fields): int;

    /** @param  array<string, mixed>  $fields */
    public function updateDeadline(int $schoolId, int $deadlineId, array $fields): void;

    /** @param  list<int>  $ids */
    public function cancelDeadlines(int $schoolId, array $ids, int $actorId): int;

    public function addExtension(int $schoolId, int $deadlineId, int $teacherId, string $until, string $reason, int $actorId): int;

    /** @param  list<int>  $ids */
    public function revokeExtensions(int $schoolId, array $ids, int $actorId): int;

    /** @param  list<int>  $sheetIds */
    public function sheetsInSchool(int $schoolId, array $sheetIds): bool;

    public function addAudit(int $schoolId, int $sheetId, ?int $committeeId, int $verdict, ?string $note, int $actorId): void;

    /**
     * The school's teachers a notice goes to: the chosen ones, or every teacher of the year with a teaching assignment.
     *
     * @param  list<int>|null  $teacherIds
     * @return list<int>
     */
    public function noticeAudience(int $schoolId, int $academicYearId, ?array $teacherIds): array;

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<int>  $teacherIds
     */
    public function createNotice(array $fields, array $teacherIds): int;

    /**
     * The signed-in teacher's notices read now.
     *
     * @param  list<int>  $noticeIds
     */
    public function markRead(int $schoolId, int $teacherId, array $noticeIds): int;

    public function teacherOfUser(int $userId): ?int;
}
