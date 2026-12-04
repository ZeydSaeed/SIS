<?php

namespace App\Application\Grading\Support;

use App\Domain\Exams\Data\AssessmentPlanSnapshot;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\Data\TeacherAssignment;
use App\Domain\Grading\Services\GradingCoverage;

/** One gradebook sheet's checked context: the plan, the period, its columns, the students and the actor's reach. */
final readonly class GradebookContext
{
    /**
     * @param  list<PlanItemSnapshot>  $items
     * @param  list<PlanItemSnapshot>  $leaves
     * @param  list<StudentPlace>  $students
     * @param  list<TeacherAssignment>  $assignments
     */
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $sectionId,
        public int $classId,
        public int $subjectId,
        public AssessmentPlanSnapshot $plan,
        public array $items,
        public PlanItemSnapshot $period,
        public array $leaves,
        public array $students,
        public bool $enterAny,
        public bool $enterOwn,
        public array $assignments,
    ) {}

    /** The actor may type this cell: school-wide entry, or a teaching assignment that covers the student and part. */
    public function canEnter(StudentPlace $student, PlanItemSnapshot $leaf): bool
    {
        if ($this->enterAny) {
            return true;
        }
        if (! $this->enterOwn) {
            return false;
        }

        return GradingCoverage::covers($this->assignments, $student, $this->subjectId, GradingPlans::componentOf($this->items, $leaf->id)?->teachingPart());
    }

    /** @return array<int, StudentPlace> */
    public function studentsById(): array
    {
        $out = [];
        foreach ($this->students as $s) {
            $out[$s->enrollmentId] = $s;
        }

        return $out;
    }

    /** @return array<int, PlanItemSnapshot> */
    public function leavesById(): array
    {
        $out = [];
        foreach ($this->leaves as $l) {
            $out[$l->id] = $l;
        }

        return $out;
    }
}
