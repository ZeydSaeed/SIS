<?php

namespace App\Application\Grading\Contracts;

/**
 * «نتيجة الطالب» reads (owner's request, 2026-12-05): one student's place, current subject results, teachers and
 * exemptions, and the current results of their class for ranking. Read only; every read is scoped to school + year.
 */
interface StudentResultReadPort
{
    /**
     * The enrollment in this school and year with its place names and its sequence in the section (by name, as the
     * section roster is ordered); null when it is not one of this school-year's enrollments.
     *
     * @return array{enrollment_id: int, student_id: int, full_name: string, student_code: ?string, branch_id: ?int, department_id: ?int, class_id: int, section_id: int, branch_name: ?string, department_name: ?string, class_name: string, section_name: string, year_name: ?string, school_name: ?string, serial: ?int, section_size: int}|null
     */
    public function student(int $schoolId, int $academicYearId, int $enrollmentId): ?array;

    /**
     * The student's current subject results, with the exemption the calculation applied (from the result's trace).
     *
     * @return list<array{subject_id: int, subject_name: string, plan_name: ?string, raw_score: ?string, adjustment_total: ?string, final_score: ?string, max_score: string, pass_score: string, status: int, exemption_id: ?int, exemption_method: ?int, exemption_score: ?string, calculated_at: ?string, nodes: list<array<string, mixed>>}>
     */
    public function results(int $schoolId, int $academicYearId, int $enrollmentId): array;

    /**
     * Current results of the active enrollments of one class (within the branch when given), for ranking; with their
     * trace nodes when a period is ranked.
     *
     * @return list<array{enrollment_id: int, section_id: int, subject_id: int, final_score: ?string, max_score: string, pass_score: string, status: int, nodes: list<array<string, mixed>>}>
     */
    public function cohort(int $schoolId, int $academicYearId, int $classId, ?int $branchId, bool $withNodes = false): array;

    /**
     * Active teaching assignments of the given subjects that cover the place (an assignment to the whole class,
     * specialization or branch covers the section).
     *
     * @param  list<int>  $subjectIds
     * @return list<array{subject_id: int, teacher_name: string, role: int}>
     */
    public function teachers(int $schoolId, int $academicYearId, ?int $branchId, ?int $departmentId, int $classId, int $sectionId, array $subjectIds): array;

    /**
     * Approved exemptions that reach the student: their own (individual) and those of their section, class,
     * specialization or the whole school (general).
     *
     * @return list<array{id: int, enrollment_id: ?int, department_id: ?int, class_id: ?int, section_id: ?int, subject_id: int, subject_name: string, method: int, score: ?string, reason: ?string, reference: ?string, decided_at: ?string}>
     */
    public function exemptions(int $schoolId, int $academicYearId, int $enrollmentId, ?int $departmentId, int $classId, int $sectionId): array;

    /**
     * Every decision / addition of the student this year (any state), with who proposed and decided it and whether the
     * current result already counts it (its id in the result's trace) — «تفاصيل القرار» (DEC-078).
     *
     * @return list<array{id: int, subject_id: int, subject_name: string, adjustment_type: int, amount: string, status: int, reason: string, reference: ?string, authority: ?string, decision_note: ?string, requested_name: ?string, decided_name: ?string, requested_at: ?string, decided_at: ?string, applied: bool}>
     */
    public function adjustments(int $schoolId, int $academicYearId, int $enrollmentId): array;

    /**
     * Who approved the gradebook sheets of each subject in the section («المدقق»), names in order.
     *
     * @param  list<int>  $subjectIds
     * @return array<int, list<string>> subject id → approvers
     */
    public function approvers(int $schoolId, int $academicYearId, int $sectionId, array $subjectIds): array;
}
