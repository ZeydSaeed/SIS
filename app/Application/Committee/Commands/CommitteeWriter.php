<?php

namespace App\Application\Committee\Commands;

use App\Application\Committee\Results\CommitteeResult;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Domain\Committee\Events\CommitteeChanged;
use App\Domain\Committee\Repositories\CommitteeRepositoryInterface;

/**
 * What every «اللجنة الامتحانية» write shares: the idempotency key (a repeated request replays the first answer),
 * one transaction, and one outbox event. The handlers check their rules first and pass the write here.
 */
final class CommitteeWriter
{
    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
        public readonly CommitteeRepositoryInterface $repo,
    ) {}

    /** The replayed answer of a key already used, or null to go on (an empty key is refused). */
    public function replay(?string $key, string $command): ?CommitteeResult
    {
        if (trim((string) $key) === '') {
            return self::result($command)::failure('committee.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find(trim((string) $key), $command);

        return $cached === null ? null : self::result($command)::replayed($cached);
    }

    /**
     * Runs the write in one transaction; it returns the touched ids and how many rows changed.
     *
     * @param  callable(): array{0: list<int>, 1: int}  $write
     */
    public function write(string $key, string $command, string $kind, int $schoolId, int $actorId, callable $write): CommitteeResult
    {
        [$ids, $count] = $this->unitOfWork->transaction(function () use ($key, $command, $kind, $schoolId, $actorId, $write): array {
            [$ids, $count] = $write();
            $this->outbox->stage(new CommitteeChanged($kind, $schoolId, $ids, $actorId, new \DateTimeImmutable));
            $this->idempotency->store(trim($key), $command, ['ids' => $ids, 'count' => $count]);

            return [$ids, $count];
        });

        return self::result($command)::success($ids, $count);
    }

    /**
     * The command's own result class (ARCH-202): «AddCommitteeMembers» → AddCommitteeMembersResult.
     *
     * @return class-string<CommitteeResult>
     */
    private static function result(string $command): string
    {
        $class = 'App\\Application\\Committee\\Results\\'.$command.'Result';
        if (! is_subclass_of($class, CommitteeResult::class)) {
            throw new \LogicException('Missing '.$command.'Result (ARCH-202).');
        }

        return $class;
    }

    /** @return list<int> */
    public static function ids(mixed $list, int $max = 500): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($list) ? $list : []), static fn (int $v): bool => $v > 0)));

        return count($ids) > $max ? [] : $ids;
    }

    public static function moment(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
