<?php

namespace App\Application\Exams\Support;

use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Exams\Contracts\ExamAdministrationAuthorityPort;
use App\Application\Exams\Results\AssessmentPlanResult;
use App\Domain\Exams\Events\AssessmentPlanChanged;
use App\Domain\Exams\Exceptions\ExamValidationException;
use App\Domain\Exams\Support\ExamIdempotencyGuard;
use App\Domain\Exams\ValueObjects\ExamAdministrationAction;

/**
 * The one write path of every assessment-plan command: idempotency key → permission + school → one transaction
 * (replay check, mutation, outbox event, idempotency record). Handlers only name the command and the mutation.
 */
final class AssessmentPlanCommandRunner
{
    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly ExamAdministrationAuthorityPort $authority,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    /**
     * @template T of AssessmentPlanResult
     *
     * @param  class-string<T>  $resultClass
     * @param  array<string, mixed>  $canonical  the command's input, for the replay fingerprint
     * @param  callable(): array{plan_id: int, item_ids?: list<int>, details?: array<string, mixed>}  $mutate
     * @return T
     */
    public function run(
        string $resultClass,
        string $commandName,
        string $action,
        int $schoolId,
        int $actorUserId,
        string $idempotencyKey,
        ?string $correlationId,
        array $canonical,
        callable $mutate,
    ): AssessmentPlanResult {
        if ($idempotencyKey === '') {
            throw ExamValidationException::missingIdempotencyKey();
        }

        $this->authority->assertCan(ExamAdministrationAction::ManagePlans, $actorUserId, $schoolId);

        $fingerprint = ExamIdempotencyGuard::fingerprint($commandName, $schoolId, ['schema_version' => 1] + $canonical);

        /** @var array{_replay: bool, plan_id: int, item_ids: list<int>} $payload */
        $payload = $this->unitOfWork->transaction(function () use ($commandName, $action, $schoolId, $actorUserId, $idempotencyKey, $correlationId, $fingerprint, $mutate): array {
            $cached = $this->idempotency->find($idempotencyKey, $commandName);
            if ($cached !== null) {
                ExamIdempotencyGuard::assertFingerprintMatch($cached, $fingerprint);

                return ['_replay' => true, 'plan_id' => (int) $cached['plan_id'], 'item_ids' => array_map('intval', (array) ($cached['item_ids'] ?? []))];
            }

            $out = $mutate();
            $itemIds = $out['item_ids'] ?? [];

            $this->outbox->stage(new AssessmentPlanChanged(
                planId: $out['plan_id'],
                schoolId: $schoolId,
                action: $action,
                details: ($out['details'] ?? []) + ['item_ids' => $itemIds],
                changedBy: $actorUserId,
                occurredAt: new \DateTimeImmutable,
            ), $correlationId);

            $this->idempotency->store($idempotencyKey, $commandName, ExamIdempotencyGuard::withFingerprint(
                ['plan_id' => $out['plan_id'], 'item_ids' => $itemIds],
                $fingerprint,
                $schoolId,
            ));

            return ['_replay' => false, 'plan_id' => $out['plan_id'], 'item_ids' => $itemIds];
        });

        return $payload['_replay']
            ? $resultClass::fromIdempotency($payload['plan_id'], $payload['item_ids'])
            : $resultClass::success($payload['plan_id'], $payload['item_ids']);
    }
}
