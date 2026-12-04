<?php

namespace App\Domain\Exams\Events;

use App\Domain\Shared\DomainEvent;

/** An assessment plan was created, edited, scoped, activated, retired or versioned (academic policy, DEC-062..065). */
final readonly class AssessmentPlanChanged implements DomainEvent
{
    /** @param  array<string, mixed>  $details */
    public function __construct(
        private int $planId,
        private int $schoolId,
        private string $action,
        private array $details,
        private int $changedBy,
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
            'plan_id' => $this->planId,
            'school_id' => $this->schoolId,
            'action' => $this->action,
            'details' => $this->details,
            'changed_by' => $this->changedBy,
            'occurred_at' => $this->occurredAt->format(\DateTimeInterface::ATOM),
        ];
    }
}
