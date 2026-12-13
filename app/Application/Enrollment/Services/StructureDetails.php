<?php

namespace App\Application\Enrollment\Services;

use App\Domain\Enrollment\Repositories\EnrollmentStructureRepositoryInterface;
use App\Domain\Enrollment\Services\EnrollmentStructureGuard;

/**
 * «الصفوف والشعب» details (owner's request, 2026-12-13) — checked and written for the class / section handlers, so
 * they stay as they were for callers that do not send them (`withDetails` false):
 *
 * - a class: its branch and department («الفرع والاختصاص»; a class name is unique within its department), its
 *   description and a typed code;
 * - a section: its «الحد الأقصى», description and a typed code.
 */
final class StructureDetails
{
    public function __construct(
        private readonly EnrollmentStructureRepositoryInterface $structure,
        private readonly EnrollmentStructureGuard $guard,
    ) {}

    /** The grade level given, or — when none is (0) — the one named like the class (made when missing). */
    public function gradeLevelFor(int $given, string $name): int
    {
        return $given > 0 || trim($name) === '' ? $given : $this->structure->gradeLevelIdForName($name);
    }

    /**
     * A class name is unique within its department (classes without one count as one group). Without details the
     * class keeps the department it has.
     */
    public function classNameTaken(int $schoolId, int $academicYearId, string $name, ?int $exceptClassId, bool $withDetails, ?int $departmentId): bool
    {
        $department = $withDetails || $exceptClassId === null ? $departmentId : $this->structure->classDepartmentId($schoolId, $exceptClassId);

        return $this->structure->classNameTakenInDepartment($schoolId, $academicYearId, $department, $name, $exceptClassId);
    }

    public function classError(int $schoolId, int $academicYearId, ?int $exceptClassId, bool $withDetails, ?int $branchId, ?int $departmentId, ?string $description, ?string $code): ?string
    {
        if (! $withDetails) {
            return null;
        }

        return $this->structure->branchDepartmentError($schoolId, $branchId, $departmentId)
            ?? $this->guard->descriptionError($description, 'enrollment.class')
            ?? $this->guard->codeError($code, $code !== null && $this->structure->classCodeTaken($schoolId, $academicYearId, $code, $exceptClassId), 'enrollment.class');
    }

    public function writeClass(int $schoolId, int $classId, bool $withDetails, ?int $branchId, ?int $departmentId, ?string $description, ?string $code, string $at): void
    {
        if ($withDetails) {
            $this->structure->writeClassDetails($schoolId, $classId, $branchId, $departmentId, $description, $code, $at);
        }
    }

    public function sectionError(int $classId, ?int $exceptSectionId, bool $withDetails, ?int $capacity, ?int $maxCapacity, int $enrolled, ?string $description, ?string $code): ?string
    {
        if (! $withDetails) {
            return null;
        }

        return $this->guard->maxCapacityError($capacity, $maxCapacity, $enrolled)
            ?? $this->guard->descriptionError($description, 'enrollment.section')
            ?? $this->guard->codeError($code, $code !== null && $this->structure->sectionCodeTaken($classId, $code, $exceptSectionId), 'enrollment.section');
    }

    public function writeSection(int $schoolId, int $sectionId, bool $withDetails, ?int $maxCapacity, ?string $description, ?string $code, string $at): void
    {
        if ($withDetails) {
            $this->structure->writeSectionDetails($schoolId, $sectionId, $maxCapacity, $description, $code, $at);
        }
    }
}
