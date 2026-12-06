<?php

namespace App\Application\Grading\Contracts;

/**
 * «النتائج» entry sheet (DEC-077, owner's request 2026-12-06): what the teachers' sheet on /results needs from the
 * gradebook — the section's current marks of the scheme's items (the assessment path of exams.student_grades, the one
 * source the gradebook, the calculation and the results read), the section's gradebook sheets, and the sums per place.
 * A fixed number of queries per call, every one bounded by the school and the year.
 */
interface SectionEntryReadPort
{
    /**
     * The current marks of the section's active students in the given scheme items (every subject).
     *
     * @param  list<int>  $itemIds
     * @return list<array{enrollment_id: int, subject_id: int, subject_name: string, item_id: int, grade_id: int, max_score: string, pass_score: string, score: ?string, is_absent: bool, is_excused: bool, status: int, entered_at: ?string, entered_by: ?string}>
     */
    public function marks(int $schoolId, int $academicYearId, int $sectionId, array $itemIds): array;

    /**
     * The section's gradebook sheets of the given entry periods (one per subject and period, when one was opened).
     *
     * @param  list<int>  $periodIds
     * @return list<array{id: int, item_id: int, subject_id: int, status: int, lock_version: int}>
     */
    public function sheets(int $schoolId, int $academicYearId, int $sectionId, array $periodIds): array;

    /**
     * How many current marks each item holds in the school-year.
     *
     * @param  list<int>  $itemIds
     * @return array<int, int> item id → marks
     */
    public function itemCounts(int $schoolId, int $academicYearId, array $itemIds): array;

    /**
     * The sums of the current marks per item · branch · specialization · class · section · subject (active students).
     * «ناجح» = at or above the item's own pass score, else the subject's pass percentage of the mark's maximum (the
     * calculator's rule).
     *
     * @param  list<int>  $itemIds
     * @return list<array{item_id: int, branch_id: ?int, department_id: ?int, class_id: int, section_id: int, subject_id: int, subject_name: string, entered: int, absent: int, passed: int, percent_sum: float}>
     */
    public function summary(int $schoolId, int $academicYearId, array $itemIds): array;

    /**
     * Every version of one mark (the student · subject · item of the given grade), oldest first; null when the grade
     * is not an assessment-path mark of this school-year.
     *
     * @return array{mark: array{grade_id: int, student_name: string, subject_name: string, item_title: string, max_score: string}, versions: list<array<string, mixed>>}|null
     */
    public function history(int $schoolId, int $academicYearId, int $gradeId): ?array;

    /**
     * The places that hold active students (branch · specialization · class · section), with their names.
     *
     * @return list<array{branch_id: int, branch: string, department_id: ?int, department: ?string, class_id: int, class: string, section_id: int, section: string}>
     */
    public function places(int $schoolId, int $academicYearId): array;

    /**
     * The year's active teaching assignments in force today, with the teacher's name and user.
     *
     * @return list<array{teacher_id: int, teacher: string, user_id: ?int, subject_id: int, subject: string, branch_id: int, department_id: ?int, class_id: ?int, section_id: ?int, part: ?int, role: int}>
     */
    public function assignments(int $schoolId, int $academicYearId): array;

    /**
     * «التقارير الأكاديمية» figures from the calculated results (current `grading.subject_results`) and the gradebook's
     * marks (DEC-077, phase 3), active students only; percentages are of each result's maximum.
     *
     * @return array{
     *     sections: list<array{section_id: int, students: int, passed_all: int, failed: int, exempt: int, incomplete: int, failed_two: int, mean: ?float}>,
     *     subjects: list<array{class_id: int, subject_id: int, results: int, passed: int, failed: int, absent: int, exempt: int, mean: ?float, highest: ?float, lowest: ?float}>,
     *     marks: list<array{subject_id: int, subject: string, section_id: int, marks: int, students: int}>,
     *     teachers: array<int, int>
     * }
     */
    public function figures(int $schoolId, int $academicYearId): array;
}
