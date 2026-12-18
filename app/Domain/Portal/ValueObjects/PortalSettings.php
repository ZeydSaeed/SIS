<?php

namespace App\Domain\Portal\ValueObjects;

/**
 * A school's «البوابات الأكاديمية» settings (PD-038): who may open their page, how long «تذكّر هذا الجهاز» lasts
 * (default a full year; 0 = the option is off) and how many wrong codes an address may try a minute / an hour.
 * Values out of range are clamped, so a stored row can never widen the limits.
 */
final readonly class PortalSettings
{
    public const DEFAULT_REMEMBER_DAYS = 365;

    public const MAX_REMEMBER_DAYS = 730;

    private function __construct(
        public bool $studentsOpen,
        public bool $teachersOpen,
        public int $rememberDays,
        public int $attemptsPerMinute,
        public int $attemptsPerHour,
    ) {}

    public static function defaults(): self
    {
        return new self(true, true, self::DEFAULT_REMEMBER_DAYS, 5, 20);
    }

    /** @param  array<string, mixed>  $stored */
    public static function fromArray(array $stored): self
    {
        $d = self::defaults();

        return new self(
            (bool) ($stored['students_open'] ?? $d->studentsOpen),
            (bool) ($stored['teachers_open'] ?? $d->teachersOpen),
            self::clamp($stored['remember_days'] ?? $d->rememberDays, 0, self::MAX_REMEMBER_DAYS),
            self::clamp($stored['attempts_per_minute'] ?? $d->attemptsPerMinute, 1, 100),
            self::clamp($stored['attempts_per_hour'] ?? $d->attemptsPerHour, 1, 1000),
        );
    }

    public function isOpen(PortalKind $kind): bool
    {
        // The committee desk is a teachers' page (their own code): it opens with the teachers' portal.
        return $kind === PortalKind::Student ? $this->studentsOpen : $this->teachersOpen;
    }

    public function remembers(): bool
    {
        return $this->rememberDays > 0;
    }

    /** @return array{students_open: bool, teachers_open: bool, remember_days: int, attempts_per_minute: int, attempts_per_hour: int} */
    public function toArray(): array
    {
        return [
            'students_open' => $this->studentsOpen,
            'teachers_open' => $this->teachersOpen,
            'remember_days' => $this->rememberDays,
            'attempts_per_minute' => $this->attemptsPerMinute,
            'attempts_per_hour' => $this->attemptsPerHour,
        ];
    }

    private static function clamp(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, is_numeric($value) ? (int) $value : $min));
    }
}
