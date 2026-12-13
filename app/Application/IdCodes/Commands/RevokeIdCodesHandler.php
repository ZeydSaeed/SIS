<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\IdCodes\Results\RevokeIdCodesResult;
use App\Application\IdCodes\Support\IdCodeIssuer;
use App\Domain\IdCodes\Events\IdCodesIssued;
use App\Domain\IdCodes\ValueObjects\IdCodeEndReason;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use DomainException;

/** Ends the active codes of the selected holders; the code stays in the history and is never given again. */
final class RevokeIdCodesHandler implements CommandHandler
{
    public const COMMAND_NAME = 'IdCodes.Revoke';

    public const MAX_IDS = 200;

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly OutboxRepository $outbox,
        private readonly IdCodeIssuer $issuer,
    ) {}

    public function handle(Command $command): RevokeIdCodesResult
    {
        assert($command instanceof RevokeIdCodesCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for RevokeIdCodes.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return RevokeIdCodesResult::fromIdempotency($cached);
        }
        $kind = IdCodeKind::tryFrom($command->kind);
        if ($kind === null || $command->ids === [] || count($command->ids) > self::MAX_IDS) {
            return RevokeIdCodesResult::failure('idcodes.nothing_selected');
        }

        $now = new \DateTimeImmutable;

        return $this->unitOfWork->transaction(function () use ($command, $kind, $now, $key): RevokeIdCodesResult {
            $ended = 0;
            foreach (array_values(array_unique($command->ids)) as $holderId) {
                $ended += $this->issuer->revoke($command->schoolId, $kind, $holderId, IdCodeEndReason::Revoked, $command->actorId, $now) ? 1 : 0;
            }
            if ($ended > 0) {
                $this->outbox->stage(new IdCodesIssued($command->schoolId, $kind->value, 'revoked', $ended, new \DateTimeImmutable));
            }
            $result = RevokeIdCodesResult::success($ended);
            $this->idempotency->store($key, self::COMMAND_NAME, $result->toCache());

            return $result;
        });
    }
}
