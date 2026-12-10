<?php

namespace App\Domain\Committee\Events;

use App\Domain\Shared\DomainEvent;

/** A committee, its members, a deadline, an extension, an audit or a notice changed (`kind`), for the outbox. */
final readonly class CommitteeChanged implements DomainEvent
{
    /** @param  list<int>  $ids */
    public function __construct(
        private string $kind,
        private int $schoolId,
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
            'school_id' => $this->schoolId,
            'ids' => $this->ids,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->format(\DateTimeInterface::ATOM),
        ];
    }
}
