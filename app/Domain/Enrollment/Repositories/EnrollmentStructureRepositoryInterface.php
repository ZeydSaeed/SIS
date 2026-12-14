<?php

namespace App\Domain\Enrollment\Repositories;

use App\Domain\Enrollment\Data\ClassSnapshot;
use App\Domain\Enrollment\Data\SectionSnapshot;
use App\Domain\Shared\ValueObjects\DisplayAppearance;

interface EnrollmentStructureRepositoryInterface
{
    /**
     * @return list<ClassSnapshot>
     */
    public function listClasses(int $schoolId, ?int $academicYearId = null): array;

    public function findClass(int $schoolId, int $classId): ?ClassSnapshot;

    /**
     * @return list<SectionSnapshot>|null null when class not in school
     */
    public function listSectionsForClass(int $schoolId, int $classId): ?array;

    public function findSection(int $schoolId, int $sectionId): ?SectionSnapshot;

    public function deactivateClass(int $schoolId, int $classId, string $at): void;

    public function reactivateClass(int $schoolId, int $classId, string $at): void;

    public function deactivateSection(int $schoolId, int $sectionId, string $at): void;

    public function reactivateSection(int $schoolId, int $sectionId, string $at): void;

    public function gradeLevelExists(int $gradeLevelId): bool;

    public function classNameTaken(int $schoolId, int $academicYearId, string $name, ?int $exceptClassId = null): bool;

    public function sectionNameTaken(int $classId, string $name, ?int $exceptSectionId = null): bool;

    /** Generates the next CLS-n code for the school/year (inside the transaction). */
    public function createClass(int $schoolId, int $academicYearId, int $gradeLevelId, string $name, ?int $capacity, string $at): int;

    public function updateClass(int $schoolId, int $classId, int $gradeLevelId, string $name, ?int $capacity, string $at): void;

    /** Generates the next SEC-n code for the class (inside the transaction). */
    public function createSection(int $schoolId, int $classId, string $name, ?int $capacity, ?int $homeroomTeacherId, string $at): int;

    public function updateSection(int $schoolId, int $sectionId, string $name, ?int $capacity, ?int $homeroomTeacherId, string $at): void;

    /**
     * «الاختصار واللون» of the year's classes and sections, by id.
     *
     * @return array{classes: array<int, array{abbreviation: string|null, color_hue: int|null}>, sections: array<int, array{abbreviation: string|null, color_hue: int|null}>}
     */
    public function appearanceForYear(int $schoolId, int $academicYearId): array;

    /** «الاختصار واللون» of a class ('class') or section ('section') of the school. */
    public function setAppearance(string $target, int $schoolId, int $id, DisplayAppearance $appearance, string $at): void;

    /**
     * «الصفوف والشعب» details (2026-12-13): a class's branch / department («الاختصاص»), description and typed code;
     * a section's «الحد الأقصى», description and typed code. Written in the caller's transaction after the row.
     */
    public function classNameTakenInDepartment(int $schoolId, int $academicYearId, ?int $departmentId, string $name, ?int $exceptClassId = null): bool;

    public function classDepartmentId(int $schoolId, int $classId): ?int;

    /**
     * The school's sections that are the only active section of their class (PD-029: such a class shows without its
     * letter everywhere), in the year (null = every year). With the class and section names for pages whose rows carry
     * no section id — `name_unique` = no other class of the year has that name, so the names alone are safe to match.
     *
     * @return list<array{id: int, class_id: int, class_name: string, name: string, name_unique: bool}>
     */
    public function soleSections(int $schoolId, ?int $academicYearId): array;

    /**
     * The grade level a class takes from its name (owner's request, 2026-12-13 — «المرحلة» is no longer asked):
     * the level of that name, made when missing — الأول / الثاني / الثالث as G1 / G2 / G3 (the reference seed),
     * any other name after the last level.
     */
    public function gradeLevelIdForName(string $name): int;

    /** Null when the branch / department may hold a class of the school (both active; the department in the branch). */
    public function branchDepartmentError(int $schoolId, ?int $branchId, ?int $departmentId): ?string;

    public function classCodeTaken(int $schoolId, int $academicYearId, string $code, ?int $exceptClassId = null): bool;

    public function sectionCodeTaken(int $classId, string $code, ?int $exceptSectionId = null): bool;

    /** `code` null keeps the code it has. */
    public function writeClassDetails(int $schoolId, int $classId, ?int $branchId, ?int $departmentId, ?string $description, ?string $code, string $at): void;

    /** `code` null keeps the code it has. */
    public function writeSectionDetails(int $schoolId, int $sectionId, ?int $maxCapacity, ?string $description, ?string $code, string $at): void;

    /**
     * @return array{classes: array<int, array{branch_id: ?int, department_id: ?int, description: ?string}>, sections: array<int, array{max_capacity: ?int, description: ?string}>}
     */
    public function detailsForYear(int $schoolId, int $academicYearId): array;

    /** Sum of the capacities of the class's active sections (a section without a capacity counts 0). */
    public function activeSectionCapacitySum(int $schoolId, int $classId): int;

    public function countActiveEnrollmentsInClass(int $schoolId, int $classId): int;

    public function countActiveEnrollmentsInSection(int $schoolId, int $sectionId): int;

    /**
     * Active enrollments per section of the school's classes in the year.
     *
     * @return array<int, int> section id → active enrollments
     */
    public function activeEnrollmentCountsBySection(int $schoolId, int $academicYearId): array;

    /**
     * Sections of every class of the school in the year (one query — structure page).
     *
     * @return list<SectionSnapshot>
     */
    public function listSectionsForYear(int $schoolId, int $academicYearId): array;
}
