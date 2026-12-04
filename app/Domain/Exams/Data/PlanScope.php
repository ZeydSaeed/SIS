<?php

namespace App\Domain\Exams\Data;

/**
 * Where a plan applies. Every null field means "any". All null = the whole school.
 * Specificity (DEC-064): subject > section > class > specialization (department) > branch > whole school.
 */
final readonly class PlanScope
{
    public function __construct(
        public ?int $branchId = null,
        public ?int $departmentId = null,
        public ?int $classId = null,
        public ?int $sectionId = null,
        public ?int $subjectId = null,
    ) {}

    public function specificity(): int
    {
        return ($this->subjectId !== null ? 32 : 0)
            + ($this->sectionId !== null ? 16 : 0)
            + ($this->classId !== null ? 8 : 0)
            + ($this->departmentId !== null ? 4 : 0)
            + ($this->branchId !== null ? 2 : 0);
    }

    public function matches(PlanPlace $place): bool
    {
        return self::fits($this->branchId, $place->branchId)
            && self::fits($this->departmentId, $place->departmentId)
            && self::fits($this->classId, $place->classId)
            && self::fits($this->sectionId, $place->sectionId)
            && self::fits($this->subjectId, $place->subjectId);
    }

    public function key(): string
    {
        return implode(':', [$this->branchId ?? 0, $this->departmentId ?? 0, $this->classId ?? 0, $this->sectionId ?? 0, $this->subjectId ?? 0]);
    }

    private static function fits(?int $scope, ?int $place): bool
    {
        return $scope === null || $scope === $place;
    }
}
