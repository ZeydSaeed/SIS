<?php

namespace App\Application\Enrollment\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Application\Enrollment\Results\CreateSectionResult;
use App\Application\Enrollment\Services\ApplyStructureStatusChange;
use App\Application\Enrollment\Services\StructureDetails;
use App\Domain\Enrollment\Contracts\HomeroomTeacherPort;
use App\Domain\Enrollment\Repositories\EnrollmentStructureRepositoryInterface;
use App\Domain\Enrollment\Services\EnrollmentStructureGuard;
use App\Domain\Enrollment\Support\EnrollmentIdempotencyGuard;
use App\Domain\Enrollment\ValueObjects\EnrollmentStructureStatus;
use App\Domain\Enrollment\ValueObjects\SectionLetter;

final class CreateSectionHandler implements CommandHandler
{
    private const COMMAND_NAME = 'CreateSection';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly EnrollmentStructureRepositoryInterface $structure,
        private readonly EnrollmentStructureGuard $guard,
        private readonly HomeroomTeacherPort $homeroomTeachers,
        private readonly IdempotencyStore $idempotency,
        private readonly ApplyStructureStatusChange $statusChange,
        private readonly StructureDetails $details,
    ) {}

    public function handle(Command $command): CreateSectionResult
    {
        assert($command instanceof CreateSectionCommand);
        $key = EnrollmentIdempotencyGuard::requireKey($command->idempotencyKey);
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return CreateSectionResult::fromIdempotency((int) $cached['section_id']);
        }

        $class = $this->structure->findClass($command->schoolId, $command->classId);
        if ($class === null) {
            return CreateSectionResult::failure('enrollment.class_not_found');
        }

        if ($class->status !== EnrollmentStructureStatus::Active->value) {
            return CreateSectionResult::failure('enrollment.class_inactive');
        }

        $letter = SectionLetter::name($command->name) ?? trim($command->name);
        $error = $this->guard->sectionNameError($command->name, $this->structure->sectionNameTaken($command->classId, $letter)) ?? $this->guard->capacityError($command->capacity, 0, 'enrollment.section')
            ?? $this->details->sectionError($command->classId, null, $command->withDetails, $command->capacity, $command->maxCapacity, 0, $command->description, $command->code);
        if ($error === null
            && $command->homeroomTeacherId !== null
            && ! $this->homeroomTeachers->isActiveTeacherOfSchoolYear($command->homeroomTeacherId, $command->schoolId, $class->academicYearId)) {
            $error = 'enrollment.section_homeroom_invalid';
        }
        if ($error !== null) {
            return CreateSectionResult::failure($error);
        }

        $at = now()->toIso8601String();
        $sectionId = $this->unitOfWork->transaction(function () use ($command, $key, $at, $letter): int {
            $id = $this->structure->createSection(
                $command->schoolId,
                $command->classId,
                $letter,
                $command->capacity,
                $command->homeroomTeacherId,
                $at,
            );
            $this->details->writeSection($command->schoolId, $id, $command->withDetails, $command->maxCapacity, $command->description, $command->code, $at);
            $this->statusChange->forSection($command->schoolId, $id, $command->classId, EnrollmentStructureStatus::Active->value, $command->status, $at);
            $this->idempotency->store($key, self::COMMAND_NAME, ['section_id' => $id]);

            return $id;
        });

        return CreateSectionResult::success($sectionId, $this->guard->capacityWarnings(
            $class->capacity,
            $this->structure->activeSectionCapacitySum($command->schoolId, $command->classId),
        ));
    }
}
