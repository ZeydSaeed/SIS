<?php

namespace App\Application\Users\Support;

use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;

/**
 * What every «المستخدمون» write shares (the Users twin of CommitteeWriter): a required idempotency key whose repeat
 * replays the first answer, one transaction, one UserAccessChanged outbox event and the stored answer.
 */
final class UsersWriter
{
    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    /**
     * The answer of a key already used (or the refusal of an empty key), or null to go on.
     *
     * @param  class-string<UsersResult>  $result
     * @param  string  $field  the stored id field: a list (`user_ids`, replayed as such) or one id (`user_id`, `role_id`)
     */
    public function replay(?string $key, string $command, string $result, string $field = 'user_ids'): ?UsersResult
    {
        if (trim((string) $key) === '') {
            return $result::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find(trim((string) $key), $command);
        if ($cached === null) {
            return null;
        }
        $value = $cached[$field] ?? [];

        return is_array($value) ? $result::replayed($value) : $result::success([(int) $value], [], true);
    }

    /**
     * Runs the write in one transaction; it returns [its value, the ids the event names, the stored answer].
     *
     * @template T
     *
     * @param  callable(): array{0: T, 1: list<int>, 2: array<string, mixed>}  $write
     * @return T
     */
    public function write(string $key, string $command, string $kind, int $actorId, callable $write): mixed
    {
        return $this->unitOfWork->transaction(function () use ($key, $command, $kind, $actorId, $write): mixed {
            [$value, $ids, $answer] = $write();
            $this->outbox->stage(new UserAccessChanged($kind, $ids, $actorId, new \DateTimeImmutable));
            $this->idempotency->store(trim($key), $command, $answer);

            return $value;
        });
    }

    /** @return list<int> the distinct ids of a request list */
    public static function ids(array $list): array
    {
        return array_values(array_unique(array_map('intval', $list)));
    }
}
