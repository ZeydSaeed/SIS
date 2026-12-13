<?php

namespace App\Application\Admission\Queries;

use App\Application\Admission\Contracts\AdmissionReadRepositoryInterface;
use App\Application\Admission\DTOs\AdmissionWorkspaceDTO;
use App\Application\Admission\Support\AdmissionWorkflowView;
use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Domain\Admission\Services\ActiveAdmissionPeriodSummarizer;
use App\Domain\Admission\Services\AdmissionPeriodDirectorateScope;

final class GetAdmissionWorkspaceHandler implements QueryHandler
{
    public function __construct(
        private readonly AdmissionReadRepositoryInterface $admission,
        private readonly ActiveAdmissionPeriodSummarizer $activePeriods,
        private readonly AdmissionPeriodDirectorateScope $directorates,
        private readonly AdmissionWorkflowView $workflow,
    ) {}

    public function handle(Query $query): AdmissionWorkspaceDTO
    {
        assert($query instanceof GetAdmissionWorkspaceQuery);

        $schoolOptions = $this->admission->schoolOptions($query->allowedSchoolIds);
        if ($query->academicYearId === null) {
            return $this->emptyWorkspace($query, $schoolOptions);
        }
        $shell = $this->admission->periodShell($query->schoolId, $query->academicYearId);
        // The current school applies only in its directorate's periods (NULL = legacy shared period).
        $summaries = $this->activePeriods->summarize(
            $this->directorates->periodsOfSchool($shell['periods'], $schoolOptions, $query->schoolId),
            $shell['period_counts'] ?? [],
        );

        $wantsAllPeriods = $query->applicationPeriodId === 0;
        $selectedId = $wantsAllPeriods
            ? 0
            : $this->activePeriods->resolveSelectedId($summaries, $query->applicationPeriodId);
        $statusScopePeriodId = $wantsAllPeriods ? null : $selectedId;
        $selected = $wantsAllPeriods
            ? null
            : $this->activePeriods->selectedSummary($summaries, $selectedId);

        $workspace = $this->admission->workspace(
            $query->schoolId,
            $query->academicYearId,
            $query->statusFilter,
            $query->includeApplications,
            $query->page,
            $query->perPage,
            $statusScopePeriodId,
            $query->search,
            $query->enrollmentStatus,
            false,
        );

        return new AdmissionWorkspaceDTO(
            // The periods table: every directorate of the user's schools.
            periods: $this->directorates->periodsOf($workspace['periods'], $this->directorates->directoratesOf($schoolOptions)),
            applications: $workspace['applications'],
            documents: $workspace['documents'],
            gradeLevels: $workspace['grade_levels'],
            schools: $workspace['schools'],
            branches: $workspace['branches'] ?? [],
            departments: $workspace['departments'],
            specializations: $workspace['specializations'],
            workflowSteps: $workspace['workflow_steps'],
            workflowProgress: $this->workflow->progress(
                $workspace['status_counts'] ?? [],
                $summaries,
                $selected,
            ),
            activePeriods: $summaries,
            selectedPeriodId: $selectedId,
            pagination: $workspace['pagination'] ?? [
                'page' => 1,
                'per_page' => $query->perPage,
                'total' => 0,
                'total_pages' => 1,
            ],
            statusTransitions: AdmissionWorkflowView::statusTransitions(),
            // Students of every school of the user, each row tagged with its school.
            acceptedStudents: $this->admission->acceptedRoster(
                $this->directorates->rosterSchoolIds($schoolOptions, $query->schoolId, $query->includeAcceptedStudents),
                $query->academicYearId,
            ),
            periodCounts: $workspace['period_counts'] ?? [],
            acceptedStudentsIncluded: $query->includeAcceptedStudents,
            schoolOptions: $schoolOptions,
        );
    }

    /**
     * No academic year exists yet (a fresh database): nothing can be filed, so every list is empty.
     *
     * @param  list<array<string, mixed>>  $schoolOptions
     */
    private function emptyWorkspace(GetAdmissionWorkspaceQuery $query, array $schoolOptions): AdmissionWorkspaceDTO
    {
        return new AdmissionWorkspaceDTO(
            periods: [],
            applications: [],
            documents: [],
            gradeLevels: [],
            schools: [],
            branches: [],
            departments: [],
            specializations: [],
            workflowSteps: [],
            workflowProgress: $this->workflow->progress([], [], null),
            pagination: ['page' => 1, 'per_page' => $query->perPage, 'total' => 0, 'total_pages' => 1],
            statusTransitions: AdmissionWorkflowView::statusTransitions(),
            acceptedStudentsIncluded: $query->includeAcceptedStudents,
            schoolOptions: $schoolOptions,
        );
    }
}
