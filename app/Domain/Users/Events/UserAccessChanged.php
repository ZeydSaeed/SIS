<?php

namespace App\Domain\Users\Events;

use App\Domain\Shared\DomainEvent;

/**
 * An account, a user's roles or a role's permissions changed (`kind`: created, updated, status, password, roles,
 * role, permissions, teacher_accounts) — for the outbox; the security audit log keeps who did it.
 */
final readonly class UserAccessChanged implements DomainEvent
{
    /** @param  list<int>  $ids */
    public function __construct(
        private string $kind,
        private array $ids,
        private int $actorId,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'kind' => $this->kind,
            'ids' => $this->ids,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->format(\DateTimeInterface::ATOM),
        ];
    }
}
