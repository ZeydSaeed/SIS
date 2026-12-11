<?php

namespace App\Application\Admission\Commands;

use App\Application\Admission\Results\ConvertApplicationToStudentResult;
use App\Application\Admission\Support\ConvertedStudentSetup;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Student\Support\StudentNameFormatter;
use App\Domain\Admission\Events\ApplicationConvertedToStudent;
use App\Domain\Admission\Exceptions\ApplicationNotConvertibleException;
use App\Domain\Admission\Exceptions\ApplicationNotFoundException;
use App\Domain\Admission\Repositories\AdmissionRepositoryInterface;
use App\Domain\Admission\ValueObjects\ApplicationStatus;
use App\Domain\Student\Events\StudentRegistered;
use App\Domain\Student\Repositories\StudentRepositoryInterface;

final class ConvertApplicationToStudentHandler implements CommandHandler
{
    private const COMMAND_NAME = 'ConvertApplicationToStudent';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly AdmissionRepositoryInterface $admission,
        private readonly StudentRepositoryInterface $students,
        private readonly ConvertedStudentSetup $setup,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    public function handle(Command $command): ConvertApplicationToStudentResult
    {
        assert($command instanceof ConvertApplicationToStudentCommand);

        $cached = $command->idempotencyKey === null ? null : $this->idempotency->find($command->idempotencyKey, self::COMMAND_NAME);
        if ($cached !== null) {
            return ConvertApplicationToStudentResult::fromIdempotency((int) $cached['application_id'], (int) $cached['student_id'], ...self::placement($cached));
        }

        $application = $this->admission->findApplicationForSchool($command->applicationId, $command->schoolId);
        if ($application === null) {
            throw ApplicationNotFoundException::forId($command->applicationId);
        }

        // Already converted (a repeat without the key): the same answer, nothing written again.
        $status = ApplicationStatus::from($application['status']);
        if ($status === ApplicationStatus::Converted && ($application['student_id'] ?? null) !== null) {
            return $this->finish($command, $application, (int) $application['student_id']);
        }
        if (! $status->canConvertToStudent()) {
            throw ApplicationNotConvertibleException::forStatus($application['status']);
        }
        $this->setup->assertNationalIdFree($application, $command->schoolId);

        $fullName = StudentNameFormatter::fullName(
            firstName: $application['first_name'],
            lastName: $application['last_name'],
            fatherName: $application['father_name'] ?? null,
            grandfatherName: $application['grandfather_name'] ?? null,
            greatGrandfatherName: $application['great_grandfather_name'] ?? null,
        );

        $studentId = $this->unitOfWork->transaction(function () use ($command, $application, $fullName): int {
            $studentCode = $this->students->generateStudentCode();
            $id = $this->students->saveNew(ConvertedStudentSetup::studentData($application, $studentCode, $fullName, $command->schoolId));
            $this->setup->copyDocuments($command->applicationId, $command->schoolId, $id);
            $this->admission->markConverted($command->applicationId, $id, $command->reviewedBy);

            $this->outbox->stage(new StudentRegistered(
                studentId: $id,
                studentCode: $studentCode,
                fullName: $fullName,
                occurredAt: new \DateTimeImmutable,
            ));
            $this->outbox->stage(new ApplicationConvertedToStudent(
                applicationId: $command->applicationId,
                studentId: $id,
                schoolId: $command->schoolId,
                applicationNumber: $application['application_number'],
                occurredAt: new \DateTimeImmutable,
            ));

            return $id;
        });

        return $this->finish($command, $application, $studentId);
    }

    /** @param  array<string, mixed>  $application */
    private function finish(ConvertApplicationToStudentCommand $command, array $application, int $studentId): ConvertApplicationToStudentResult
    {
        if ($command->idempotencyKey !== null) {
            $this->idempotency->store($command->idempotencyKey, self::COMMAND_NAME, [
                'application_id' => $command->applicationId,
                'student_id' => $studentId,
                'academic_year_id' => $application['academic_year_id'] ?? null,
                'branch_id' => $application['branch_id'] ?? null,
                'specialization_id' => $application['specialization_id'] ?? null,
                'grade_level_id' => $application['grade_level_id'] ?? null,
                'department_name' => $application['department_name'] ?? null,
            ]);
        }

        return ConvertApplicationToStudentResult::success($command->applicationId, $studentId, ...self::placement($application));
    }

    /**
     * The student's placement taken from the application (or the stored answer): year, branch, specialization, grade
     * level, department name.
     *
     * @param  array<string, mixed>  $row
     * @return array{0: int|null, 1: int|null, 2: int|null, 3: int|null, 4: string|null}
     */
    private static function placement(array $row): array
    {
        $int = static fn (string $key): ?int => isset($row[$key]) ? (int) $row[$key] : null;
        $department = $row['department_name'] ?? null;

        return [$int('academic_year_id'), $int('branch_id'), $int('specialization_id'), $int('grade_level_id'), is_string($department) ? $department : null];
    }
}
