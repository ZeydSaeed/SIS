<?php

namespace App\Application\Grading\Contracts;

/** Read models of the «نظام الدرجات» pages (server-side filters, no SELECT *, school-scoped; RLS applies). */
interface GradingReadPort
{
    /** Whether the grading migration (2026_12_01_200000) is applied on this database. */
    public function ready(): bool;

    /**
     * Counts for the dashboard and the side panel, at the side panel's filters (each one id or several; none = the year).
     *
     * @param  array<string, list<int>|null>  $filters
     * @return array<string, mixed>
     */
    public function dashboard(int $schoolId, int $academicYearId, array $filters = []): array;

    /**
     * «تقدّم إدخال الدرجات» alone (the dashboard's table): each subject's sheets by state, at the side panel's filters.
     *
     * @param  array<string, list<int>|null>  $filters
     * @return list<array<string, mixed>>
     */
    public function progress(int $schoolId, int $academicYearId, array $filters = []): array;

    /** @return array{sections: list<array<string, mixed>>, subjects: list<array<string, mixed>>, classes: list<array<string, mixed>>, departments: list<array<string, mixed>>, branches: list<array<string, mixed>>} */
    public function lookups(int $schoolId, int $academicYearId): array;

    /**
     * @param  array{status?: ?int, section_id?: ?int, subject_id?: ?int}  $filters
     * @return list<array<string, mixed>>
     */
    public function sheets(int $schoolId, int $academicYearId, array $filters): array;

    /** @return array<string, mixed>|null */
    public function sheet(int $schoolId, int $sheetId): ?array;

    public function sheetIdFor(int $schoolId, int $academicYearId, int $itemId, int $subjectId, int $sectionId): ?int;

    /** @return list<array<string, mixed>> */
    public function sheetEvents(int $schoolId, int $sheetId): array;

    /**
     * «سجل الدرجات» heading: the school and year names and the teachers (main / assistant) of the subject at the place.
     *
     * @param  array{branch_id?: ?int, department_id?: ?int, class_id?: ?int, section_id?: ?int}  $place
     * @return array{school: ?string, year: ?string, subject: ?string, main: list<string>, assistant: list<string>}
     */
    public function registerHeading(int $schoolId, int $academicYearId, array $place, int $subjectId): array;

    /**
     * Every mark ever stored for one student in one subject (a change voids the old row and adds a new one), newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function gradeHistory(int $schoolId, int $academicYearId, int $enrollmentId, int $subjectId): array;

    /**
     * @param  array{section_id?: ?int, subject_id?: ?int, status?: ?int}  $filters
     * @return list<array<string, mixed>>
     */
    public function results(int $schoolId, int $academicYearId, array $filters): array;

    /**
     * «النتائج النهائية ومعالجتها» (DEC-078): the current subject results of the students at the filters, grouped by
     * student (at most `$limit` students, ordered by class, section and name), with who approved each section's sheets.
     *
     * Each subject carries `nodes` from its calculation trace: all of them when `$allNodes` (the chosen periods need
     * the whole tree), otherwise only the yearly coursework node — the exemption label's input (QA-D-005: the whole
     * trace of a school's 12,000 results did not fit a 256 MB PHP process).
     *
     * @param  array<string, mixed>  $filters
     * @return array{students: list<array<string, mixed>>, more: bool, approvers: array<int, array<int, list<string>>>}
     */
    public function finalResults(int $schoolId, int $academicYearId, array $filters, int $limit, bool $allNodes = true): array;

    /**
     * «نتائج الطلاب» › «الفترة» (owner's request, 2026-12-14): the current approved (finalized) marks of the chosen
     * entry periods at the place filters — shown before any calculation, ordered by class, section, student, subject.
     *
     * @param  array<string, mixed>  $filters
     * @param  list<int>  $itemIds  the chosen entry periods (exam items)
     * @return list<array{enrollment_id: int, subject_id: int, item_id: int, score: ?string, max_score: string, absent: bool, excused: bool, section_id: int, student_name: string, student_code: ?string, subject_name: string, section_name: string, class_name: string}>
     */
    public function approvedPeriodMarks(int $schoolId, int $academicYearId, array $filters, array $itemIds, int $limit): array;

    /** @return array<string, mixed>|null */
    public function result(int $schoolId, int $resultId): ?array;

    /**
     * «تقارير الطلاب» › the students' objections to their marks (exams.grade_reviews) at the panel's places and subjects
     * (owner's request, 2026-12-08), newest first.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{id: int, number: string, student_name: string, student_code: ?string, class_name: string, section_name: string, subject_name: string, status: string, score: ?string, reason: string, requested_at: string, decided_at: ?string}>
     */
    public function objections(int $schoolId, int $academicYearId, array $filters): array;

    /** @return array{student: array<string, mixed>|null, results: list<array<string, mixed>>} */
    public function transcript(int $schoolId, int $academicYearId, int $enrollmentId): array;

    /** @return list<array<string, mixed>> enrollments of the year matching a name / code */
    /** @param  array{branch_id?: ?int, department_id?: ?int, class_id?: ?int}  $place */
    public function students(int $schoolId, int $academicYearId, string $search, int $limit, array $place = []): array;

    /** @return list<array<string, mixed>> */
    /** @param  array{branch_id?: ?int, department_id?: ?int, class_id?: ?int}  $place */
    public function decisions(string $table, int $schoolId, int $academicYearId, ?int $status, array $place = []): array;

    /** @return list<array<string, mixed>> */
    /**
     * @param  array{branch_id?: ?int, department_id?: ?int, class_id?: ?int, section_id?: ?int, subject_id?: ?int, part?: ?string, role?: ?int, status?: ?int}  $filters
     *                                                                                                                                                                     strict: a place matches only an assignment that names it; `part` = 'whole' or a part code
     */
    public function assignments(int $schoolId, int $academicYearId, ?int $teacherUserId, array $filters = []): array;

    /**
     * «التقارير» at the side panel's filters (each one id or several; none = all).
     *
     * @param  array{branch_id?: ?list<int>, department_id?: ?list<int>, class_id?: ?list<int>, section_id?: ?list<int>, subject_id?: ?list<int>, plan_id?: ?list<int>, period_id?: ?list<int>, teacher_id?: ?list<int>, status?: ?list<int>}  $filters
     * @return array<string, mixed>
     */
    public function reports(int $schoolId, int $academicYearId, array $filters = []): array;
}
