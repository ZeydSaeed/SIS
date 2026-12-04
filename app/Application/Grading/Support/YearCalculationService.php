<?php

namespace App\Application\Grading\Support;

use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\GradingStatusStore;
use App\Application\Contracts\UnitOfWork;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Domain\Shared\Exceptions\SisDomainException;

/**
 * «احتساب الكل» (runs on the queue): every section of the year that has gradebook sheets — when all its marks are
 * approved — gets its decision marks applied (if the user may decide) and every subject's results committed, each
 * section in its own transaction. A section with marks still to approve is skipped and reported, never half-done.
 */
final class YearCalculationService
{
    public function __construct(
        private readonly GradebookStorePort $store,
        private readonly DecisionMarksService $decisions,
        private readonly ResultsService $results,
        private readonly GradingAuthorityPort $authority,
        private readonly GradingStatusStore $status,
        private readonly UnitOfWork $unitOfWork,
    ) {}

    /** @return array<string, mixed> */
    public function run(int $schoolId, int $academicYearId, int $actorUserId): array
    {
        if (! $this->authority->allows($actorUserId, $schoolId, GradingAbility::Calculate)) {
            throw GradingException::forbidden();
        }
        $decide = $this->authority->allows($actorUserId, $schoolId, GradingAbility::Decide);
        $state = ['status' => 'running', 'started_at' => now()->toIso8601String(), 'sections' => 0, 'done' => 0, 'skipped' => 0, 'written' => 0, 'skipped_sections' => []];
        $this->status->putYearCalculation($schoolId, $academicYearId, $state);

        foreach ($this->store->yearSections($schoolId, $academicYearId) as $sectionId) {
            $state['sections']++;
            try {
                $written = $this->unitOfWork->transaction(function () use ($schoolId, $academicYearId, $sectionId, $actorUserId, $decide): int {
                    $subjects = $this->store->sectionSubjects($schoolId, $academicYearId, $sectionId);
                    foreach ($subjects as $subjectId) {
                        if ($this->results->calculate($schoolId, $academicYearId, $sectionId, $subjectId)['not_final'] > 0) {
                            throw GradingException::notApproved(1);
                        }
                    }
                    if ($decide) {
                        $this->decisions->apply($schoolId, $academicYearId, $sectionId, $actorUserId);
                    }
                    $written = 0;
                    foreach ($subjects as $subjectId) {
                        $written += (int) $this->results->commit($schoolId, $academicYearId, $sectionId, $subjectId, $actorUserId)['written'];
                    }

                    return $written;
                });
                $state['done']++;
                $state['written'] += $written;
            } catch (SisDomainException $e) {
                $state['skipped']++;
                $state['skipped_sections'][] = ['section_id' => $sectionId, 'code' => $e->errorCode()];
            }
            $this->status->putYearCalculation($schoolId, $academicYearId, $state);
        }

        $state['status'] = 'done';
        $state['finished_at'] = now()->toIso8601String();
        $this->status->putYearCalculation($schoolId, $academicYearId, $state);

        return $state;
    }
}
