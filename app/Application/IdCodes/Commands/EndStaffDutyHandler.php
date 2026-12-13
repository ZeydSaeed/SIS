<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Application\IdCodes\Results\EndStaffDutyResult;
use App\Application\IdCodes\Support\IdCodeIssuer;
use App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface;
use App\Domain\IdCodes\ValueObjects\IdCodeEndReason;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use DomainException;

final class EndStaffDutyHandler implements CommandHandler
{
    public const COMMAND_NAME = 'IdCodes.EndDuty';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly IdCodeRepositoryInterface $codes,
        private readonly IdCodeIssuer $issuer,
    ) {}

    public function handle(Command $command): EndStaffDutyResult
    {
        assert($command instanceof EndStaffDutyCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for EndStaffDuty.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return EndStaffDutyResult::fromIdempotency($cached);
        }
        $duty = $this->codes->duty($command->schoolId, $command->dutyId);
        if ($duty === null || $duty['effective_to'] !== null) {
            return EndStaffDutyResult::failure('idcodes.duty_unknown');
        }
        if (\DateTimeImmutable::createFromFormat('!Y-m-d', $command->effectiveTo) === false) {
            return EndStaffDutyResult::failure('idcodes.date_invalid');
        }

        return $this->unitOfWork->transaction(function () use ($command, $key): EndStaffDutyResult {
            // The code first: once the duty is ended it is no longer a holder.
            $this->issuer->revoke($command->schoolId, IdCodeKind::Duty, $command->dutyId, IdCodeEndReason::Left, $command->actorId, new \DateTimeImmutable);
            $this->codes->endDuty($command->schoolId, $command->dutyId, $command->effectiveTo, $command->actorId);
            $result = EndStaffDutyResult::success(1, id: $command->dutyId);
            $this->idempotency->store($key, self::COMMAND_NAME, $result->toCache());

            return $result;
        });
    }
}
