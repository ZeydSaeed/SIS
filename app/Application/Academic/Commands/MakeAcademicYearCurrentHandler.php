<?php

namespace App\Application\Academic\Commands;

use App\Application\Academic\Results\MakeAcademicYearCurrentResult;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Domain\Academic\Events\AcademicYearChanged;
use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use App\Domain\Academic\Services\AcademicYearGuard;
use DomainException;

final class MakeAcademicYearCurrentHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Academic.MakeAcademicYearCurrent';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly OutboxRepository $outbox,
        private readonly AcademicYearRepositoryInterface $years,
        private readonly AcademicYearGuard $guard,
    ) {}

    public function handle(Command $command): MakeAcademicYearCurrentResult
    {
        assert($command instanceof MakeAcademicYearCurrentCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for MakeAcademicYearCurrent.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return MakeAcademicYearCurrentResult::fromIdempotency((int) $cached['id']);
        }
        // Only an active year can be the current one.
        $error = $this->guard->currentRejection($this->years->findById($command->academicYearId));
        if ($error !== null) {
            return MakeAcademicYearCurrentResult::failure($error);
        }

        $id = $this->unitOfWork->transaction(function () use ($command, $key): int {
            $this->years->makeCurrent($command->academicYearId);
            $this->outbox->stage(new AcademicYearChanged($command->academicYearId, 'made_current', new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['id' => $command->academicYearId]);

            return $command->academicYearId;
        });

        return MakeAcademicYearCurrentResult::success($id);
    }
}
