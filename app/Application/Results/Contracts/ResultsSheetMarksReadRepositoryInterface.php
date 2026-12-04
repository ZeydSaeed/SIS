<?php

namespace App\Application\Results\Contracts;

/**
 * Read model of the «النتائج» section sheet's marks (owner's request, 2026-11-30): the official marks of one section
 * in one exam, and one mark's history. Reads only `exams.*` (the marks' one source), the users who entered them and
 * the correction / void reasons kept in the outbox payloads; nothing is written here.
 */
interface ResultsSheetMarksReadRepositoryInterface
{
    /**
     * Non-cancelled exams of the year with at least one active seat of a student of the section.
     *
     * @return list<array{id: int, name: string}>
     */
    public function exams(int $schoolId, int $academicYearId, int $sectionId): array;

    /**
     * The exams' non-cancelled sessions with an active seat of the section, each seat with its current mark and its
     * exam's mark type (2026-12-01: the sheet shows one mark type, one subject across the types, or all of them).
     *
     * @param  list<int>  $examIds
     * @return list<array{session_id: int, exam_type_id: int, subject_id: int, subject_name: string, max_grade: int, pass_grade: int,
     *     session_status: int, exam_enrollment_id: int, enrollment_id: int, grade_id: ?int, score: ?string, is_absent: bool,
     *     grade_status: ?int, entered_at: ?string, entered_by: ?string}>
     */
    public function marks(int $schoolId, int $academicYearId, array $examIds, int $sectionId): array;

    /**
     * Every version of the seat's mark (current, corrected, voided), oldest first, with who entered it; the
     * correction / void reasons by grade id; and the review requests filed on any version.
     *
     * @return array{seat: ?array{exam_enrollment_id: int, student_name: string, subject_name: string, exam_name: string, max_grade: int},
     *     versions: list<array{id: int, score: ?string, is_absent: bool, max_score: string, status: int, is_current: bool,
     *     correction_of_grade_id: ?int, entered_by: ?string, entered_at: string, finalized_at: ?string, updated_at: string}>,
     *     reasons: array<int, array{kind: string, reason: string, by: ?string, at: string}>,
     *     reviews: list<array{review_number: string, grade_id: int, status: string, reason: string, requested_by: ?string,
     *     requested_at: ?string, decided_by: ?string, decided_at: ?string, decision_note: ?string}>}
     */
    public function history(int $schoolId, int $academicYearId, int $examEnrollmentId): array;

    /**
     * The year's terms (direct entry, 2026-11-30: marks are entered per term and mark type, the exam is behind it).
     *
     * @return list<array{id: int, name: string, start_date: string, end_date: string}>
     */
    public function terms(int $academicYearId): array;

    /**
     * The school's mark types (the exam types: their weights make the term result).
     *
     * @return list<array{id: int, name: string}>
     */
    public function examTypes(int $schoolId): array;

    /** The non-cancelled exam of the term and type (the oldest when several), or null. */
    public function examFor(int $schoolId, int $academicYearId, int $termId, int $examTypeId): ?int;

    /**
     * The exam's non-cancelled session of the subject (the oldest) and the enrollment's active seat in it.
     *
     * @return array{session_id: ?int, session_status: ?int, seat_id: ?int}
     */
    public function slot(int $schoolId, int $examId, int $subjectId, int $enrollmentId): array;

    /**
     * The year's places that hold active students: branch, specialization (department) and section — «إدخال الدرجات»
     * lists these only, never every branch × specialization × grade × section (owner's request, 2026-11-30).
     *
     * @return list<array{branch_id: int, department_id: ?int, section_id: int}>
     */
    public function occupiedPlaces(int $schoolId, int $academicYearId): array;

    /**
     * The class's curriculum order of its subjects (owner's request, 2026-12-01: the sheet's columns follow the
     * curriculum — «التربية الإسلامية», «اللغة العربية», … — not the alphabet).
     *
     * @return array<int, int> subject id => position
     */
    public function subjectOrder(int $schoolId, int $academicYearId, int $classId): array;

    /**
     * The current official marks of the term per mark type (the side card «الامتحانات», 2026-12-01).
     *
     * @return array<int, int> exam type id => marks
     */
    public function typeCounts(int $schoolId, int $academicYearId, int $termId): array;

    /**
     * The exams' current marks summed per mark type, place (branch, specialization, class, section) and subject — the
     * sheet's «حسب المدرس» and «حسب المكان» views (2026-12-01). Pass = score at or above the session's pass mark.
     *
     * @param  list<int>  $examIds
     * @return list<array{exam_type_id: int, branch_id: ?int, department_id: ?int, class_id: int, section_id: int, subject_id: int,
     *     subject_name: string, entered: int, absent: int, passed: int, percent_sum: float}>
     */
    public function summary(int $schoolId, int $academicYearId, array $examIds): array;

    /**
     * The year's active students per place (branch, specialization, class, section).
     *
     * @return list<array{branch_id: ?int, department_id: ?int, class_id: int, section_id: int, students: int}>
     */
    public function placeStudents(int $schoolId, int $academicYearId): array;
}
