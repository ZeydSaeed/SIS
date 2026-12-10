<?php

namespace App\Application\Committee\Contracts;

/** What the «اللجنة الامتحانية» pages show (read only; school and year bounded; filtered and paged on the server). */
interface CommitteeReadPort
{
    /** @return array<string, int> the home's, the rail's and the dashboard's counts */
    public function overview(int $schoolId, int $academicYearId): array;

    /** @return list<array<string, mixed>> */
    public function committees(int $schoolId, int $academicYearId): array;

    /** @return list<array<string, mixed>> the members (in force and ended) of the committee, or of every committee */
    public function members(int $schoolId, int $academicYearId, ?int $committeeId): array;

    /** @return list<array<string, mixed>> */
    public function deadlines(int $schoolId, int $academicYearId): array;

    /** @return list<array<string, mixed>> */
    public function extensions(int $schoolId, int $academicYearId): array;

    /**
     * Every gradebook sheet with its teachers, students, entered marks (and their share), covering deadline, lateness
     * and the committee's latest audit.
     *
     * @param  array{status?: list<int>|null, subject_id?: list<int>|null, class_id?: list<int>|null, teacher_id?: list<int>|null, flag?: list<int>|null, search?: ?string}  $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function sheets(int $schoolId, int $academicYearId, array $filters, int $page, int $perPage): array;

    /** @return list<array<string, mixed>> each teacher's sheets, approvals, late sheets, corrections asked, entry share */
    public function teacherReport(int $schoolId, int $academicYearId): array;

    /** @return list<array<string, mixed>> */
    public function notices(int $schoolId, int $academicYearId): array;

    /** @return array{notices: list<array<string, mixed>>, deadlines: list<array<string, mixed>>} the signed-in teacher's */
    public function inbox(int $schoolId, int $academicYearId, int $teacherId): array;

    /** The teacher record of a signed-in account, if it has one. */
    public function teacherOfUser(int $userId): ?int;
}
