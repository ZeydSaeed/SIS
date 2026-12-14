<?php

namespace App\Application\Grading\Contracts;

use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Data\SheetRecord;
use App\Domain\Grading\Data\StoredMark;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;
use App\Domain\Grading\ValueObjects\SheetAction;

/** Writes of the gradebook: sheets, their event log and the official marks (exams.student_grades, ADR-026). */
interface GradebookStorePort
{
    /** @return array{class_id: int, academic_year_id: int}|null */
    public function section(int $schoolId, int $sectionId): ?array;

    /** @return list<StudentPlace> active enrollments of the section in the year, by name */
    public function sectionRoster(int $schoolId, int $academicYearId, int $sectionId): array;

    /** Pass grade of the subject out of 100 (curriculum.subjects.pass_grade), as a two-place string. */
    public function subjectPassGrade(int $subjectId): string;

    public function subjectExists(int $subjectId): bool;

    /** @return list<int> the sections that have gradebook sheets in this year */
    public function yearSections(int $schoolId, int $academicYearId): array;

    /** @return list<int> the subjects that have a gradebook sheet in this section and year */
    public function sectionSubjects(int $schoolId, int $academicYearId, int $sectionId): array;

    /**
     * The curriculum types of each subject (أساسي 1، اختصاص 2، عملي 3، نظري 4 — «أولويات القرار»).
     *
     * @param  list<int>  $subjectIds
     * @return array<int, list<int>> subject id → its types
     */
    public function subjectTypes(array $subjectIds): array;

    public function lockSheet(int $schoolId, int $academicYearId, int $itemId, int $subjectId, int $sectionId): ?SheetRecord;

    public function lockSheetById(int $sheetId, int $schoolId): ?SheetRecord;

    public function createSheet(int $schoolId, int $academicYearId, int $planId, int $itemId, int $subjectId, int $sectionId, int $actorUserId): SheetRecord;

    /**
     * Moves the sheet and bumps its lock version; `$stamp` = submitted | reviewed | approved | locked | null.
     * `$selfApproved`: approved by the one who submitted it («مدير النظام» only, PD-031).
     */
    public function updateSheet(int $sheetId, GradebookSheetStatus $status, ?string $stamp, int $actorUserId, ?string $note, bool $selfApproved = false): void;

    public function touchSheet(int $sheetId): void;

    public function addEvent(int $sheetId, int $schoolId, SheetAction $action, ?GradebookSheetStatus $from, GradebookSheetStatus $to, ?string $note, int $affected, int $actorUserId): void;

    /**
     * @param  list<int>  $enrollmentIds
     * @param  list<int>  $itemIds
     * @return array<int, array<int, StoredMark>> enrollment id → item id → current mark
     */
    public function currentMarks(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds, array $itemIds): array;

    public function insertMark(
        StudentPlace $student,
        int $schoolId,
        int $academicYearId,
        int $subjectId,
        int $planId,
        int $itemId,
        Mark $mark,
        string $maxScore,
        bool $finalized,
        ?int $correctionOf,
        ?string $note,
        int $actorUserId,
    ): int;

    public function voidMark(int $gradeId, int $academicYearId): void;

    /**
     * @param  list<int>  $enrollmentIds
     * @param  list<int>  $itemIds
     */
    public function finalizeMarks(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds, array $itemIds): int;
}
