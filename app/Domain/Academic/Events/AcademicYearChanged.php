<?php

namespace App\Domain\Academic\Events;

use App\Domain\Shared\DomainEvent;

/** «السنوات الدراسية»: a year's name/dates were changed, or it became the current year. */
final readonly class AcademicYearChanged implements DomainEvent
{
    public function __construct(
        private int $academicYearId,
        private string $change,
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
            'academic_year_id' => $this->academicYearId,
            'change' => $this->change,
            'occurred_at' => $this->occurredAt->format(\DateTimeInterface::ATOM),
        ];
    }
}
