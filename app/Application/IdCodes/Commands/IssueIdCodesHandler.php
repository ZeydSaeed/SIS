<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\IdCodes\Contracts\IdCodeIssueQueue;
use App\Application\IdCodes\Results\IssueIdCodesResult;
use App\Application\IdCodes\Support\IdCodeBatch;
use App\Domain\IdCodes\Events\IdCodesIssued;
use App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use DomainException;

/**
 * Issues codes in bulk or for one holder (cyber_security's IssueStudentCodes, generalised to every kind). More than
 * INLINE_LIMIT holders → the queue (Constitution: bulk work never blocks the request).
 */
final class IssueIdCodesHandler implements CommandHandler
{
    public const COMMAND_NAME = 'IdCodes.Issue';

    public const INLINE_LIMIT = 100;

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
        private readonly OutboxRepository $outbox,
        private readonly IdCodeRepositoryInterface $codes,
        private readonly IdCodeBatch $batch,
        private readonly IdCodeIssueQueue $queue,
    ) {}

    public function handle(Command $command): IssueIdCodesResult
    {
        assert($command instanceof IssueIdCodesCommand);
        $key = trim($command->idempotencyKey);
        if ($key === '') {
            throw new DomainException('Idempotency key is required for IssueIdCodes.');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return IssueIdCodesResult::fromIdempotency($cached);
        }

        $kind = IdCodeKind::tryFrom($command->kind);
        $checked = $this->batch->check($command, $kind);
        if ($kind === null || $checked['error'] !== null) {
            return IssueIdCodesResult::failure($checked['error'] ?? 'idcodes.target_invalid');
        }

        $now = new \DateTimeImmutable;
        $holders = $this->codes->holderIds($command->schoolId, $kind, $command->target, $command->ids, $now->format('Y-m-d'));
        if (! $command->inline && count($holders) > self::INLINE_LIMIT) {
            $this->queue->dispatch($command->forQueue());
            $result = IssueIdCodesResult::queued(count($holders));
            $this->idempotency->store($key, self::COMMAND_NAME, $result->toCache());

            return $result;
        }

        $run = $this->batch->run($command, $kind, $holders, $checked['category'], $now);
        $result = IssueIdCodesResult::success($run['issued'], count($holders) === 1 ? $run['last'] : null);
        $this->unitOfWork->transaction(function () use ($command, $kind, $run, $key, $result): void {
            if ($run['issued'] > 0) {
                $this->outbox->stage(new IdCodesIssued($command->schoolId, $kind->value, 'issued', $run['issued'], new \DateTimeImmutable));
            }
            $this->idempotency->store($key, self::COMMAND_NAME, $result->toCache());
        });

        return $result;
    }
}
