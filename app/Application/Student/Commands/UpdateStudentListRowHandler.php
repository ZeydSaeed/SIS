<?php

namespace App\Application\Student\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Student\Results\UpdateStudentListRowResult;
use App\Application\Student\Services\StudentEnrollmentPlacementSync;
use App\Application\Student\Support\StudentListRowMerge;
use App\Application\Student\Support\StudentNameFormatter;
use App\Domain\Student\Events\StudentProfileUpdated;
use App\Domain\Student\Exceptions\DuplicateNationalIdException;
use App\Domain\Student\Exceptions\StudentNotFoundException;
use App\Domain\Student\Repositories\StudentRepositoryInterface;

final class UpdateStudentListRowHandler implements CommandHandler
{
    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly StudentRepositoryInterface $students,
        private readonly OutboxRepository $outbox,
        private readonly StudentEnrollmentPlacementSync $placementSync,
    ) {}

    public function handle(Command $command): UpdateStudentListRowResult
    {
        assert($command instanceof UpdateStudentListRowCommand);

        $existing = $this->students->findByIdForSchool($command->studentId, $command->schoolId);
        if ($existing === null) {
            throw StudentNotFoundException::forId($command->studentId);
        }

        $current = $this->students->findUpdateData($command->studentId, $command->schoolId);
        if ($current === null) {
            throw StudentNotFoundException::forId($command->studentId);
        }

        $fullName = StudentNameFormatter::fullName(
            firstName: $command->firstName,
            lastName: $command->lastName,
            fatherName: $command->has('father_name') ? $command->fatherName : $current->fatherName,
            grandfatherName: $command->has('grandfather_name') ? $command->grandfatherName : $current->grandfatherName,
            greatGrandfatherName: $command->has('great_grandfather_name')
                ? $command->greatGrandfatherName
                : $current->greatGrandfatherName,
            middleName: $current->middleName,
        );

        $placement = $this->placementSync->prepare(
            $command->studentId,
            $command->schoolId,
            $current->admittedClassName,
            $command->requestedAdmittedClassName(),
        );

        $data = StudentListRowMerge::merge($command, $current, $fullName);
        if ($data->nationalId !== null && $data->nationalId !== $current->nationalId
            && $this->students->existsByNationalId($data->nationalId, $command->studentId)) {
            throw DuplicateNationalIdException::forNationalId($data->nationalId);
        }

        $this->unitOfWork->transaction(function () use ($command, $data, $fullName, $placement): void {
            $this->students->update($command->studentId, $data);
            $this->placementSync->afterSave($command->studentId, $command->schoolId, $placement);
            $this->outbox->stage(new StudentProfileUpdated(
                studentId: $command->studentId,
                fullName: $fullName,
                occurredAt: new \DateTimeImmutable,
            ));
        });

        return UpdateStudentListRowResult::success($command->studentId);
    }
}
