<?php

namespace App\Application\Teachers\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\IdCodes\Support\IdCodeIssuer;
use App\Application\Teachers\Results\AssignTeacherNewCodeResult;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use App\Domain\Teachers\Repositories\TeacherRepositoryInterface;
use App\Domain\Teachers\Services\TeacherCodeGenerator;
use App\Domain\Teachers\Support\TeacherIdempotencyGuard;

/**
 * «تعيين رقم جديد»: draws a code no teacher has, then changes it through ChangeTeacherEmployeeCodeHandler
 * (same guard, outbox event and idempotency — a retried request returns the code already set).
 */
final class AssignTeacherNewCodeHandler implements CommandHandler
{
    /** A clash is about one in 2.8 × 10^10 per pair; a few draws always suffice. */
    private const MAX_DRAWS = 20;

    public function __construct(
        private readonly TeacherRepositoryInterface $teachers,
        private readonly TeacherCodeGenerator $codes,
        private readonly ChangeTeacherEmployeeCodeHandler $change,
        private readonly IdCodeIssuer $idCodes,
    ) {}

    public function handle(Command $command): AssignTeacherNewCodeResult
    {
        assert($command instanceof AssignTeacherNewCodeCommand);
        $key = TeacherIdempotencyGuard::requireKey($command->idempotencyKey);

        if (! $this->teachers->belongsToSchool($command->teacherId, $command->schoolId)) {
            return AssignTeacherNewCodeResult::failure(['teachers.not_found']);
        }

        // One source with «الأرقام التعريفية» (2026-12-18): with an active teachers category the code is drawn there
        // (its letter and shape); without one, the old generator as before.
        $category = $this->idCodes->activeCategory($command->schoolId, IdCodeKind::Teacher);
        for ($draw = 0; $draw < self::MAX_DRAWS; $draw++) {
            $code = $category !== null ? $this->idCodes->draw($category['prefix']) : $this->codes->generate();
            if (! $this->teachers->employeeCodeExists($code) && ! $this->idCodes->codeTaken($code)) {
                return AssignTeacherNewCodeResult::fromChange($this->change->handle(new ChangeTeacherEmployeeCodeCommand(
                    schoolId: $command->schoolId,
                    teacherId: $command->teacherId,
                    employeeCode: $code,
                    idempotencyKey: $key,
                    actorId: $command->actorId,
                    academicYearId: $command->academicYearId,
                )));
            }
        }

        return AssignTeacherNewCodeResult::failure(['teachers.employee_code_taken']);
    }
}
