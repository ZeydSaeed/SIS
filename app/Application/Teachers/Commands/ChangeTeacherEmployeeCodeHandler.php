<?php

namespace App\Application\Teachers\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\IdCodes\Support\IdCodeIssuer;
use App\Application\Teachers\Results\ChangeTeacherEmployeeCodeResult;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use App\Domain\Teachers\Events\TeacherEmployeeCodeChanged;
use App\Domain\Teachers\Repositories\TeacherRepositoryInterface;
use App\Domain\Teachers\Services\ChangeTeacherEmployeeCodeGuard;
use App\Domain\Teachers\Support\TeacherIdempotencyGuard;

final class ChangeTeacherEmployeeCodeHandler implements CommandHandler
{
    private const COMMAND_NAME = 'ChangeTeacherEmployeeCode';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly TeacherRepositoryInterface $teachers,
        private readonly ChangeTeacherEmployeeCodeGuard $guard,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
        private readonly IdCodeIssuer $idCodes,
    ) {}

    public function handle(Command $command): ChangeTeacherEmployeeCodeResult
    {
        assert($command instanceof ChangeTeacherEmployeeCodeCommand);
        $key = TeacherIdempotencyGuard::requireKey($command->idempotencyKey);
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return ChangeTeacherEmployeeCodeResult::fromIdempotency(
                (int) $cached['teacher_id'],
                (string) $cached['employee_code'],
            );
        }

        $code = strtoupper(trim($command->employeeCode));
        $error = $this->guard->rejectionCode($command->schoolId, $command->teacherId, $code);
        if ($error !== null) {
            return ChangeTeacherEmployeeCodeResult::failure([$error]);
        }

        $current = $this->teachers->findInSchool($command->teacherId, $command->schoolId)?->employeeCode ?? '';
        $changed = strcasecmp($current, $code) !== 0;
        // A code is never given twice (PD-028): one that was ever issued, or sits on a student, is refused.
        if ($changed && $this->idCodes->codeTaken($code)) {
            return ChangeTeacherEmployeeCodeResult::failure(['teachers.employee_code_taken']);
        }

        $now = new \DateTimeImmutable;
        $this->unitOfWork->transaction(function () use ($command, $key, $code, $changed, $now): void {
            // One source with «الأرقام التعريفية» (2026-12-18): the old code ends as «replaced» there, the new one is
            // recorded with its history, and the teacher's record and account take it.
            if ($changed) {
                $this->idCodes->assignGiven($command->schoolId, IdCodeKind::Teacher, $command->teacherId, $code, $command->academicYearId, $command->actorId, $now);
            }
            $this->outbox->stage(new TeacherEmployeeCodeChanged(
                $command->teacherId,
                $command->schoolId,
                $code,
                new \DateTimeImmutable,
            ));
            $this->idempotency->store($key, self::COMMAND_NAME, [
                'teacher_id' => $command->teacherId,
                'employee_code' => $code,
            ]);
        });

        return ChangeTeacherEmployeeCodeResult::success($command->teacherId, $code);
    }
}
