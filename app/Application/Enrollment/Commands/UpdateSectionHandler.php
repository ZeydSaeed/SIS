<?php

namespace App\Application\Enrollment\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Application\Enrollment\Results\UpdateSectionResult;
use App\Application\Enrollment\Services\ApplyStructureStatusChange;
use App\Application\Enrollment\Services\StructureDetails;
use App\Domain\Enrollment\Contracts\HomeroomTeacherPort;
use App\Domain\Enrollment\Repositories\EnrollmentStructureRepositoryInterface;
use App\Domain\Enrollment\Services\EnrollmentStructureGuard;
use App\Domain\Enrollment\Support\EnrollmentIdempotencyGuard;
use App\Domain\Enrollment\ValueObjects\SectionLetter;

final class UpdateSectionHandler implements CommandHandler
{
    private const COMMAND_NAME = 'UpdateSection';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly EnrollmentStructureRepositoryInterface $structure,
        private readonly EnrollmentStructureGuard $guard,
        private readonly HomeroomTeacherPort $homeroomTeachers,
        private readonly IdempotencyStore $idempotency,
        private readonly ApplyStructureStatusChange $statusChange,
        private readonly StructureDetails $details,
    ) {}

    public function handle(Command $command): UpdateSectionResult
    {
        assert($command instanceof UpdateSectionCommand);
        $key = EnrollmentIdempotencyGuard::requireKey($command->idempotencyKey);
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return UpdateSectionResult::fromIdempotency((int) $cached['section_id']);
        }

        $section = $this->structure->findSection($command->schoolId, $command->sectionId);
        $class = $section === null ? null : $this->structure->findClass($command->schoolId, $section->classId);
        if ($section === null || $class === null) {
            return UpdateSectionResult::failure('enrollment.section_not_found');
        }

        $letter = SectionLetter::name($command->name) ?? trim($command->name);
        $enrolled = $this->structure->countActiveEnrollmentsInSection($command->schoolId, $command->sectionId);
        $error = $this->guard->sectionNameError($command->name, $this->structure->sectionNameTaken($section->classId, $letter, $command->sectionId))
            ?? $this->guard->capacityError($command->capacity, $enrolled, 'enrollment.section')
            ?? $this->details->sectionError($section->classId, $command->sectionId, $command->withDetails, $command->capacity, $command->maxCapacity, $enrolled, $command->description, $command->code);
        // An unchanged homeroom stays valid even if that teacher later left the school.
        if ($error === null
            && $command->homeroomTeacherId !== null
            && $command->homeroomTeacherId !== $section->homeroomTeacherId
            && ! $this->homeroomTeachers->isActiveTeacherOfSchoolYear($command->homeroomTeacherId, $command->schoolId, $class->academicYearId)) {
            $error = 'enrollment.section_homeroom_invalid';
        }
        if ($error !== null) {
            return UpdateSectionResult::failure($error);
        }

        $at = now()->toIso8601String();
        $this->unitOfWork->transaction(function () use ($command, $key, $at, $section, $letter): void {
            $this->structure->updateSection(
                $command->schoolId,
                $command->sectionId,
                $letter,
                $command->capacity,
                $command->homeroomTeacherId,
                $at,
            );
            $this->details->writeSection($command->schoolId, $command->sectionId, $command->withDetails, $command->maxCapacity, $command->description, $command->code, $at);
            $this->statusChange->forSection($command->schoolId, $command->sectionId, $section->classId, $section->status, $command->status, $at);
            $this->idempotency->store($key, self::COMMAND_NAME, ['section_id' => $command->sectionId]);
        });

        return UpdateSectionResult::success($command->sectionId, $this->guard->capacityWarnings(
            $class->capacity,
            $this->structure->activeSectionCapacitySum($command->schoolId, $section->classId),
        ));
    }
}
