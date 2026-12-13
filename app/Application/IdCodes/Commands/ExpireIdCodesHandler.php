<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Application\IdCodes\Contracts\SchoolScopeRunner;
use App\Application\IdCodes\Results\ExpireIdCodesResult;
use App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface;
use DomainException;

final class ExpireIdCodesHandler implements CommandHandler
{
    public const COMMAND_NAME = 'IdCodes.Expire';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly IdCodeRepositoryInterface $codes,
        private readonly SchoolScopeRunner $scope,
    ) {}

    public function handle(Command $command): ExpireIdCodesResult
    {
        assert($command instanceof ExpireIdCodesCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for ExpireIdCodes.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return ExpireIdCodesResult::fromIdempotency($cached);
        }

        $ended = 0;
        $at = (new \DateTimeImmutable)->format('Y-m-d H:i:s');
        foreach ($command->schoolId !== null ? [$command->schoolId] : $this->codes->schoolIds() as $schoolId) {
            $ended += (int) $this->scope->run($schoolId, fn (): int => $this->unitOfWork->transaction(function () use ($schoolId, $command, $at): int {
                $due = $this->codes->dueForExpiry($schoolId, $command->today);
                foreach ($due as $row) {
                    $this->codes->endCode($row['id'], $row['reason'], null, $at);
                }

                return count($due);
            }));
        }
        $result = ExpireIdCodesResult::success($ended);
        $this->idempotency->store($key, self::COMMAND_NAME, $result->toCache());

        return $result;
    }
}
