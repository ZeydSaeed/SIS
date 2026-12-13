<?php

namespace App\Domain\IdCodes\Events;

use App\Domain\Shared\DomainEvent;

/** «الأرقام التعريفية»: codes were issued (or ended) for holders of one kind. Never carries the codes. */
final readonly class IdCodesIssued implements DomainEvent
{
    public function __construct(
        private int $schoolId,
        private int $kind,
        private string $action,
        private int $count,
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
            'school_id' => $this->schoolId,
            'kind' => $this->kind,
            'action' => $this->action,
            'count' => $this->count,
            'occurred_at' => $this->occurredAt->format(\DateTimeInterface::ATOM),
        ];
    }
}
