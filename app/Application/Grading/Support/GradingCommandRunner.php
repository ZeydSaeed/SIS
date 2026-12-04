<?php

namespace App\Application\Grading\Support;

use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\UnitOfWork;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Domain\Grading\Exceptions\GradingException;

/**
 * Every «نظام الدرجات» write goes through here: school context + scope check, idempotency (the same key replays the
 * first answer; the same key with another request is refused), and one database transaction.
 */
final class GradingCommandRunner
{
    public function __construct(
        private readonly GradingAuthorityPort $authority,
        private readonly UnitOfWork $unitOfWork,
        private readonly IdempotencyStore $idempotency,
    ) {}

    /**
     * @param  array<string, mixed>  $canonical  the request, for the replay fingerprint
     * @param  callable(): array<string, mixed>  $mutate
     * @return array<string, mixed>
     */
    public function run(string $commandName, int $schoolId, int $actorUserId, string $idempotencyKey, array $canonical, callable $mutate): array
    {
        if (trim($idempotencyKey) === '') {
            throw GradingException::idempotencyKeyRequired();
        }
        $this->authority->assertSchool($actorUserId, $schoolId);
        $fingerprint = hash('sha256', (string) json_encode([$commandName, $schoolId, $actorUserId, $canonical]));

        return $this->unitOfWork->transaction(function () use ($commandName, $idempotencyKey, $fingerprint, $schoolId, $mutate): array {
            $cached = $this->idempotency->find($idempotencyKey, $commandName);
            if ($cached !== null) {
                if (($cached['_fingerprint'] ?? null) !== $fingerprint) {
                    throw GradingException::idempotencyMismatch();
                }
                unset($cached['_fingerprint']);

                return $cached + ['replayed' => true];
            }

            $out = $mutate();
            $this->idempotency->store($idempotencyKey, $commandName, $out + ['_fingerprint' => $fingerprint, 'school_id' => $schoolId]);

            return $out + ['replayed' => false];
        });
    }
}
