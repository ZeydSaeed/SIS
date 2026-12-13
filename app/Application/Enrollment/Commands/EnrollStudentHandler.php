<?php

namespace App\Application\Enrollment\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Enrollment\Results\EnrollStudentResult;
use App\Domain\Enrollment\Data\CreateEnrollmentData;
use App\Domain\Enrollment\Events\StudentEnrolled;
use App\Domain\Enrollment\Exceptions\PlacementCapacityReachedException;
use App\Domain\Enrollment\Exceptions\StudentAlreadyEnrolledException;
use App\Domain\Enrollment\Exceptions\StudentInactiveException;
use App\Domain\Enrollment\Repositories\EnrollmentPlacementRepositoryInterface;
use App\Domain\Enrollment\Repositories\EnrollmentRepositoryInterface;
use App\Domain\Enrollment\Repositories\StudentReadRepositoryInterface;
use App\Domain\Enrollment\Services\EnrollmentPlacementGuard;
use App\Domain\Enrollment\Specifications\EligibleForEnrollmentSpecification;
use App\Domain\Student\Exceptions\StudentNotFoundException;

final class EnrollStudentHandler implements CommandHandler
{
    private const COMMAND_NAME = 'EnrollStudent';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly EnrollmentRepositoryInterface $enrollments,
        private readonly StudentReadRepositoryInterface $students,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
        private readonly EnrollmentPlacementRepositoryInterface $placement,
        private readonly EligibleForEnrollmentSpecification $eligibility = new EligibleForEnrollmentSpecification,
    ) {}

    public function handle(Command $command): EnrollStudentResult
    {
        assert($command instanceof EnrollStudentCommand);

        if ($command->idempotencyKey !== null) {
            $cached = $this->idempotency->find($command->idempotencyKey, self::COMMAND_NAME);
            if ($cached !== null) {
                return EnrollStudentResult::fromIdempotency(
                    (int) $cached['enrollment_id'],
                    (string) $cached['enrollment_number'],
                );
            }
        }

        $student = $this->students->findById($command->studentId);
        if ($student === null) {
            throw StudentNotFoundException::forId($command->studentId);
        }

        $reasons = $this->eligibility->unsatisfiedReasons($student);
        if ($reasons !== []) {
            throw StudentInactiveException::withReasons($reasons);
        }

        if ($this->enrollments->hasActiveEnrollment($command->studentId, $command->academicYearId)) {
            throw StudentAlreadyEnrolledException::forYear($command->studentId, $command->academicYearId);
        }

        $this->assertValidPlacement($command);
        (new EnrollmentPlacementGuard($this->placement))->assertDateWithinYear($command->academicYearId, $command->effectiveFrom);

        $result = $this->unitOfWork->transaction(function () use ($command): array {
            if ($this->placement->placementIsFull($command->classId, $command->sectionId, $command->academicYearId)) {
                throw PlacementCapacityReachedException::forPlacement($command->classId, $command->sectionId);
            }
            // Past «السعة المسموح بها» but within «الحد الأقصى»: enrolled, with a warning (2026-12-13).
            $overAllowed = $this->placement->sectionOverAllowedCapacity($command->sectionId, $command->academicYearId);

            $enrollmentNumber = $this->enrollments->generateEnrollmentNumber(
                $command->schoolId,
                $command->academicYearId,
            );

            $enrollmentId = $this->enrollments->save(new CreateEnrollmentData(
                studentId: $command->studentId,
                academicYearId: $command->academicYearId,
                schoolId: $command->schoolId,
                classId: $command->classId,
                sectionId: $command->sectionId,
                enrollmentNumber: $enrollmentNumber,
                effectiveFrom: $command->effectiveFrom,
                specializationId: $command->specializationId,
                branchId: $command->branchId,
                departmentId: $command->departmentId,
                enrolledBy: $command->enrolledBy,
            ));

            $this->outbox->stage(new StudentEnrolled(
                enrollmentId: $enrollmentId,
                studentId: $command->studentId,
                schoolId: $command->schoolId,
                academicYearId: $command->academicYearId,
                classId: $command->classId,
                sectionId: $command->sectionId,
                enrollmentNumber: $enrollmentNumber,
                enrolledBy: $command->enrolledBy,
                occurredAt: new \DateTimeImmutable,
            ));

            return ['id' => $enrollmentId, 'enrollment_number' => $enrollmentNumber, 'over_allowed' => $overAllowed];
        });

        if ($command->idempotencyKey !== null) {
            $this->idempotency->store($command->idempotencyKey, self::COMMAND_NAME, [
                'enrollment_id' => $result['id'],
                'enrollment_number' => $result['enrollment_number'],
            ]);
        }

        $warnings = $command->departmentId !== null
            && ! $this->placement->hasActiveCurriculum($command->departmentId, $command->classId, $command->academicYearId)
            ? ['enrollment.no_curriculum_for_placement']
            : [];
        if ($result['over_allowed']) {
            $warnings[] = 'enrollment.section_over_allowed_capacity';
        }

        return EnrollStudentResult::success($result['id'], $result['enrollment_number'], $warnings);
    }

    private function assertValidPlacement(EnrollStudentCommand $command): void
    {
        (new EnrollmentPlacementGuard($this->placement))->assertValid(
            schoolId: $command->schoolId,
            academicYearId: $command->academicYearId,
            studentId: $command->studentId,
            classId: $command->classId,
            sectionId: $command->sectionId,
            branchId: $command->branchId,
            departmentId: $command->departmentId,
        );
    }
}
