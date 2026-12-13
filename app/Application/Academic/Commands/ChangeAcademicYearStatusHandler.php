<?php

namespace App\Application\Academic\Commands;

use App\Application\Academic\Results\ChangeAcademicYearStatusResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Domain\Academic\Events\AcademicYearChanged;
use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use App\Domain\Academic\Services\AcademicYearGuard;
use DomainException;

final class ChangeAcademicYearStatusHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Academic.ChangeAcademicYearStatus';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly OutboxRepository $outbox,
        private readonly AcademicYearRepositoryInterface $years,
        private readonly AcademicYearGuard $guard,
    ) {}

    public function handle(Command $command): ChangeAcademicYearStatusResult
    {
        assert($command instanceof ChangeAcademicYearStatusCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for ChangeAcademicYearStatus.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return ChangeAcademicYearStatusResult::fromIdempotency((int) $cached['id']);
        }
        $ids = array_values(array_unique($command->academicYearIds));
        foreach ($ids as $id) {
            $year = $this->years->findById($id);
            $error = $year === null ? 'academic.year_not_found' : $this->guard->statusRejection($year, $command->status);
            if ($error !== null) {
                return ChangeAcademicYearStatusResult::failure($error);
            }
        }
        if ($ids === []) {
            return ChangeAcademicYearStatusResult::failure('academic.year_not_found');
        }

        $this->unitOfWork->transaction(function () use ($ids, $command, $key): void {
            foreach ($ids as $id) {
                $this->years->setStatus($id, $command->status);
                $this->outbox->stage(new AcademicYearChanged($id, 'status:'.$command->status, new \DateTimeImmutable));
            }
            $this->idempotency->store($key, self::COMMAND_NAME, ['id' => $ids[0]]);
        });

        return ChangeAcademicYearStatusResult::success($ids[0]);
    }
}
