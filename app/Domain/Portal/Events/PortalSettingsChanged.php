<?php

namespace App\Domain\Portal\Events;

use App\Domain\Shared\DomainEvent;

/** «البوابات الأكاديمية»: a school's portal settings were saved (version = the row's new version). */
final readonly class PortalSettingsChanged implements DomainEvent
{
    public function __construct(
        private int $schoolId,
        private int $version,
        private int $actorUserId,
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
            'version' => $this->version,
            'actor_user_id' => $this->actorUserId,
            'occurred_at' => $this->occurredAt->format(\DateTimeInterface::ATOM),
        ];
    }
}
