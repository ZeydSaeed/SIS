<?php

namespace App\Application\IdCodes\Support;

use App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface;
use App\Domain\IdCodes\Services\IdCodeGenerator;
use App\Domain\IdCodes\Services\ValidityPolicy;
use App\Domain\IdCodes\ValueObjects\IdCodeEndReason;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use App\Domain\IdCodes\ValueObjects\ValidityMode;

/**
 * Gives one holder a new code, or ends its code (inside the caller's transaction). The holder is locked first; its
 * active code ends as «replaced»; a student's / teacher's record takes the new code. A holder whose code was made
 * before this registry keeps it until it is given a new one.
 */
final class IdCodeIssuer
{
    /** A clash is about one in 2.8 × 10^10 per pair; a few draws always suffice. */
    private const MAX_DRAWS = 20;

    public function __construct(
        private readonly IdCodeRepositoryInterface $codes,
        private readonly IdCodeGenerator $generator,
    ) {}

    /**
     * @param  array{id: int, prefix: string, validity_mode: int, validity_value: ?int}|null  $category  null = the duty's own category
     * @return string|null the new code; null when the holder is not the school's (skipped)
     */
    public function issue(int $schoolId, IdCodeKind $kind, int $holderId, ?array $category, ?int $academicYearId, ?int $actorId, \DateTimeImmutable $now): ?string
    {
        $holder = $this->codes->lockHolder($schoolId, $kind, $holderId);
        if ($holder === null) {
            return null;
        }
        $category ??= $holder['category_id'] !== null ? $this->codes->category($schoolId, $holder['category_id']) : null;
        if ($category === null) {
            return null;
        }
        $code = $this->draw($category['prefix']);
        $this->record($schoolId, $kind, $holderId, $holder, $category, $code, $academicYearId, $actorId, $now);

        return $code;
    }

    /**
     * A code chosen elsewhere (2026-12-18 — «تعيين رقم جديد» / «تغيير الرقم» of the teachers page): it goes through
     * this registry like any other, so both pages show one code and its history. Without an active category of the
     * kind the old code still ends and the record takes the new one (shown as «legacy», as before this registry).
     *
     * @return bool false when the holder is not the school's
     */
    public function assignGiven(int $schoolId, IdCodeKind $kind, int $holderId, string $code, ?int $academicYearId, ?int $actorId, \DateTimeImmutable $now): bool
    {
        $holder = $this->codes->lockHolder($schoolId, $kind, $holderId);
        if ($holder === null) {
            return false;
        }
        if ($holder['active'] !== null && strcasecmp($holder['active']['code'], $code) === 0) {
            return true;
        }
        $category = $this->codes->activeCategoryForKind($schoolId, $kind);
        if ($category === null) {
            if ($holder['active'] !== null) {
                $this->codes->endCode($holder['active']['id'], IdCodeEndReason::Replaced, $actorId, $now->format('Y-m-d H:i:s'));
            }
            $this->codes->writeRecordCode($schoolId, $kind, $holderId, $code, $holder['active']['code'] ?? $holder['record_code'], $now->format('Y-m-d H:i:s'));

            return true;
        }
        $this->record($schoolId, $kind, $holderId, $holder, $category, $code, $academicYearId, $actorId, $now);

        return true;
    }

    /** The kind's active category (its letter), or null. */
    public function activeCategory(int $schoolId, IdCodeKind $kind): ?array
    {
        return $this->codes->activeCategoryForKind($schoolId, $kind);
    }

    /** Whether a code was ever given (codes are never given twice) or sits on a record. */
    public function codeTaken(string $code): bool
    {
        return $this->codes->codeTaken(strtoupper($code));
    }

    /** A free code with the letter. */
    public function draw(string $prefix): string
    {
        for ($i = 0; $i < self::MAX_DRAWS; $i++) {
            $code = $this->generator->generate($prefix);
            if (! $this->codes->codeTaken($code)) {
                return $code;
            }
        }

        throw new \RuntimeException('No free code could be drawn.');
    }

    /**
     * Ends the active code as «replaced», records the new one and writes it on the student's / teacher's record.
     *
     * @param  array{record_code: ?string, active: ?array{id: int, code: string}}  $holder
     * @param  array{id: int, prefix: string, validity_mode: int, validity_value: ?int}  $category
     */
    private function record(int $schoolId, IdCodeKind $kind, int $holderId, array $holder, array $category, string $code, ?int $academicYearId, ?int $actorId, \DateTimeImmutable $now): void
    {
        $at = $now->format('Y-m-d H:i:s');
        if ($holder['active'] !== null) {
            $this->codes->endCode($holder['active']['id'], IdCodeEndReason::Replaced, $actorId, $at);
        }
        $this->codes->insertCode([
            'school_id' => $schoolId,
            'category_id' => $category['id'],
            'holder_type' => $kind->value,
            'holder_id' => $holderId,
            'code' => $code,
            'previous_code' => $holder['active']['code'] ?? $holder['record_code'],
            'issued_year_id' => $academicYearId,
            'valid_from' => $now->format('Y-m-d'),
            'valid_until' => ValidityPolicy::validUntil(
                ValidityMode::from($category['validity_mode']),
                $category['validity_value'],
                $now,
                $category['validity_mode'] === ValidityMode::AcademicYears->value ? $this->codes->yearEnds($academicYearId) : [],
            ),
            'issued_by' => $actorId,
            'issued_at' => $at,
        ]);
        if ($kind !== IdCodeKind::Duty) {
            $this->codes->writeRecordCode($schoolId, $kind, $holderId, $code, $holder['record_code'], $at);
        }
    }

    /** Ends the holder's active code without a new one; false when it has none. */
    public function revoke(int $schoolId, IdCodeKind $kind, int $holderId, IdCodeEndReason $reason, ?int $actorId, \DateTimeImmutable $now): bool
    {
        $holder = $this->codes->lockHolder($schoolId, $kind, $holderId);
        if ($holder === null || $holder['active'] === null) {
            return false;
        }
        $this->codes->endCode($holder['active']['id'], $reason, $actorId, $now->format('Y-m-d H:i:s'));

        return true;
    }
}
