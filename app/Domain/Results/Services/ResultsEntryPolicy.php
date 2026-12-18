<?php

namespace App\Domain\Results\Services;

use DateInterval;
use DateTimeImmutable;

/**
 * When a teacher may type marks (DEC-077, phase 2) — the two stored «النتائج» settings, enforced on the server:
 *
 * - «إدخال الدرجات / إعلان النتائج» (page `entry-window`): `open` = the places (branch · specialization · class ·
 *   section name) whose entry is open. Nothing stored yet = every place open (the school has not used the page; a
 *   closed default would lock every teacher out at once).
 * - «وصول المدرسين» (page `teacher-access`): `mode` edit / timed / view_only / blocked; for edit and timed an optional
 *   limit (days + hours + minutes) counted from each mark's first entry, and / or a last date (`until`).
 *
 * It binds the teachers only (who enter their own assignments); whoever may enter any mark is not limited by it.
 */
final readonly class ResultsEntryPolicy
{
    private const MODES = ['edit', 'timed', 'view_only', 'blocked'];

    /**
     * @param  list<string>|null  $openPlaces  null = no entry window stored (every place open)
     */
    private function __construct(
        private string $mode,
        private ?array $openPlaces,
        private ?int $limitMinutes,
        private ?string $until,
    ) {}

    /**
     * @param  array<string, mixed>|null  $window  the stored `entry-window` settings
     * @param  array<string, mixed>|null  $access  the stored `teacher-access` settings
     */
    public static function fromSettings(?array $window, ?array $access): self
    {
        $open = null;
        if ($window !== null && is_array($window['open'] ?? null)) {
            $open = array_values(array_filter($window['open'], 'is_string'));
        }

        $access ??= [];
        $mode = is_string($access['mode'] ?? null) && in_array($access['mode'], self::MODES, true) ? $access['mode'] : 'edit';
        $minutes = self::whole($access['days'] ?? null) * 1440 + self::whole($access['hours'] ?? null) * 60 + self::whole($access['minutes'] ?? null);
        $until = is_string($access['until'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $access['until']) === 1 ? $access['until'] : null;
        $limited = $mode === 'edit' || $mode === 'timed';

        return new self($mode, $open, $limited && $minutes > 0 ? $minutes : null, $limited ? $until : null);
    }

    /**
     * «صلاحيات المدرسين» (page `teacher-permissions`, DEC-087 — cyber_security's SectionAccess): the narrowest setting
     * wins — the section's mode, else the teacher's, else this (the school's «وصول المدرسين»). The teacher's own time
     * limit (days / hours / minutes and / or a last date) replaces the school's as a whole; the section's «ساعات
     * السماح» add to the limit counted from each mark's first entry. Limits bind only the edit / timed modes, as before.
     *
     * @param  array<string, mixed>|null  $teacher  the teacher's stored setting
     * @param  array<string, mixed>|null  $section  the section's (teaching assignment's) stored setting
     */
    public function forTeacher(?array $teacher, ?array $section): self
    {
        $pick = static fn (?array $s): ?string => is_string($s['mode'] ?? null) && in_array($s['mode'], self::MODES, true) ? $s['mode'] : null;
        $mode = $pick($section) ?? $pick($teacher) ?? $this->mode;
        $ownMinutes = self::whole($teacher['days'] ?? null) * 1440 + self::whole($teacher['hours'] ?? null) * 60 + self::whole($teacher['minutes'] ?? null);
        $ownUntil = is_string($teacher['until'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $teacher['until']) === 1 ? $teacher['until'] : null;
        $own = $ownMinutes > 0 || $ownUntil !== null;
        $limited = $mode === 'edit' || $mode === 'timed';
        $minutes = $own ? ($ownMinutes > 0 ? $ownMinutes : null) : $this->limitMinutes;
        $until = $own ? $ownUntil : $this->until;
        $grant = self::whole($section['grantHours'] ?? null) * 60;
        if ($minutes !== null && $grant > 0) {
            $minutes += $grant;
        }

        return new self($mode, $this->openPlaces, $limited ? $minutes : null, $limited ? $until : null);
    }

    /** The place's key as the entry-window page stores it: «branch:specialization:class:section name». */
    public static function placeKey(?int $branchId, ?int $departmentId, int $classId, string $sectionName): string
    {
        return ($branchId ?? 0).':'.($departmentId ?? 0).':'.$classId.':'.$sectionName;
    }

    /** «بلا دخول»: the teacher may not even open the entry sheet. */
    public function blocksAccess(): bool
    {
        return $this->mode === 'blocked';
    }

    /** «مشاهدة فقط» / «بلا دخول»: nothing may be typed. */
    public function mayEnter(DateTimeImmutable $now): bool
    {
        if ($this->mode === 'view_only' || $this->mode === 'blocked') {
            return false;
        }

        // «أو حتى تاريخ»: the whole last day counts.
        return $this->until === null || $now->format('Y-m-d') <= $this->until;
    }

    public function placeOpen(string $placeKey): bool
    {
        return $this->openPlaces === null || in_array($placeKey, $this->openPlaces, true);
    }

    /**
     * A mark already entered may still be changed: within the limit counted from its first entry (no limit = always).
     */
    public function mayChange(?string $firstEnteredAt, DateTimeImmutable $now): bool
    {
        if ($this->limitMinutes === null || $firstEnteredAt === null) {
            return true;
        }
        $first = new DateTimeImmutable($firstEnteredAt);

        return $now <= $first->add(new DateInterval('PT'.$this->limitMinutes.'M'));
    }

    private static function whole(mixed $value): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }
        if (is_string($value) && preg_match('/^\d{1,7}$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return 0;
    }
}
