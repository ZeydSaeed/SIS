<?php

namespace App\Application\Grading\Contracts;

/**
 * «اللجنة الامتحانية» › مواعيد الإدخال (PD-016): the committee's active deadlines that cover a sheet, each with the
 * actor teacher's extension, if any. Read before a teacher's marks are saved.
 */
interface EntryDeadlinePort
{
    /**
     * @return list<array{opens_at: ?\DateTimeImmutable, closes_at: \DateTimeImmutable, extended_until: ?\DateTimeImmutable}>
     */
    public function covering(int $schoolId, int $academicYearId, int $sectionId, int $classId, int $subjectId, int $itemId, int $actorUserId): array;
}
