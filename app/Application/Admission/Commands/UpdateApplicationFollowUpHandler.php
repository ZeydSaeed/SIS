<?php

namespace App\Application\Admission\Commands;

use App\Application\Admission\Results\UpdateApplicationFollowUpResult;
use App\Application\Admission\Support\FollowUpRowPreparer;
use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Domain\Admission\Events\ApplicationFollowUpUpdated;
use App\Domain\Admission\Repositories\AdmissionRepositoryInterface;

final class UpdateApplicationFollowUpHandler implements CommandHandler
{
    private const COMMAND_NAME = 'UpdateApplicationFollowUp';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly AdmissionRepositoryInterface $admission,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
        private readonly FollowUpRowPreparer $rows,
    ) {}

    public function handle(Command $command): UpdateApplicationFollowUpResult
    {
        assert($command instanceof UpdateApplicationFollowUpCommand);

        if ($command->updates === []) {
            return UpdateApplicationFollowUpResult::failure(['No follow-up updates were provided.']);
        }

        if ($command->idempotencyKey !== null) {
            $cached = $this->idempotency->find($command->idempotencyKey, self::COMMAND_NAME);
            if ($cached !== null) {
                /** @var list<int> $cachedIds */
                $cachedIds = array_map('intval', $cached['application_ids'] ?? []);

                return UpdateApplicationFollowUpResult::fromIdempotency($cachedIds);
            }
        }

        $prepared = [];
        $applicationIds = [];

        foreach ($command->updates as $update) {
            $row = $this->rows->prepare($update, $command->schoolId);
            $prepared[] = $row;
            $applicationIds[] = $row->applicationId;
        }

        $this->unitOfWork->transaction(function () use ($command, $prepared): void {
            foreach ($prepared as $row) {
                $this->admission->updateFollowUp($row);
                $this->outbox->stage(new ApplicationFollowUpUpdated(
                    applicationId: $row->applicationId,
                    schoolId: $command->schoolId,
                    occurredAt: new \DateTimeImmutable,
                ));
            }
        });

        if ($command->idempotencyKey !== null) {
            $this->idempotency->store($command->idempotencyKey, self::COMMAND_NAME, [
                'application_ids' => $applicationIds,
            ]);
        }

        return UpdateApplicationFollowUpResult::success($applicationIds);
    }
}
