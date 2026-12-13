<?php

namespace App\Application\Academic\Commands;

use App\Application\Academic\Results\SaveAcademicYearResult;
use App\Application\Academic\Support\AcademicYearCalendarWriter;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Database\StudentGradesPartitionManager;
use App\Domain\Academic\Events\AcademicYearChanged;
use App\Domain\Academic\Events\AcademicYearCreated;
use App\Domain\Academic\Exceptions\AcademicTermException;
use App\Domain\Academic\Services\AcademicYearCalendarRules;
use App\Domain\Academic\Services\AcademicYearGuard;
use App\Domain\Academic\ValueObjects\AcademicYearStatus;
use DomainException;

/**
 * «السنوات الدراسية» › the year's page: the year and its calendar (terms, shared breaks, other items) in one
 * transaction. A new year gets its partition of the grades table after commit.
 */
final class SaveAcademicYearHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Academic.SaveAcademicYear';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly OutboxRepository $outbox,
        private readonly AcademicYearGuard $guard,
        private readonly AcademicYearCalendarWriter $writer,
    ) {}

    public function handle(Command $command): SaveAcademicYearResult
    {
        assert($command instanceof SaveAcademicYearCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for SaveAcademicYear.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SaveAcademicYearResult::fromIdempotency((int) $cached['id']);
        }

        $code = trim($command->code);
        $name = trim($command->name);
        $error = $this->guard->saveRejection($command->academicYearId, $code, $name, $command->startDate, $command->endDate, $command->status)
            ?? ($command->makeCurrent && $command->status !== AcademicYearStatus::Active->value ? 'academic.year_not_active' : null);
        $checked = AcademicYearCalendarRules::check($command->startDate, $command->endDate, $command->terms, $command->breaks, $command->events);
        $error ??= $checked['error'];
        if ($error !== null) {
            return SaveAcademicYearResult::failure($error);
        }

        $created = $command->academicYearId === null;
        try {
            $id = $this->unitOfWork->transaction(function () use ($command, $code, $name, $checked, $key, $created): int {
                $id = $this->writer->write($command, $code, $name, $checked['terms']);
                $this->outbox->stage($created
                    ? new AcademicYearCreated($id, $code, new \DateTimeImmutable)
                    : new AcademicYearChanged($id, 'updated', new \DateTimeImmutable));
                $this->idempotency->store($key, self::COMMAND_NAME, ['id' => $id]);

                return $id;
            });
        } catch (AcademicTermException $e) {
            return SaveAcademicYearResult::failure($e->errorCode());
        }

        if ($created) {
            // DDL (CREATE TABLE … PARTITION OF) after the row is committed — as CreateAcademicYearHandler.
            StudentGradesPartitionManager::ensurePartitionForAcademicYear($id);
        }

        return SaveAcademicYearResult::success($id);
    }
}
