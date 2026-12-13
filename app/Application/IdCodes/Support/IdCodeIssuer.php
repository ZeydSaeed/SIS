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
        $at = $now->format('Y-m-d H:i:s');
        if ($holder['active'] !== null) {
            $this->codes->endCode($holder['active']['id'], IdCodeEndReason::Replaced, $actorId, $at);
        }
        $code = $this->draw($category['prefix']);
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

        return $code;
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

    private function draw(string $prefix): string
    {
        for ($i = 0; $i < self::MAX_DRAWS; $i++) {
            $code = $this->generator->generate($prefix);
            if (! $this->codes->codeTaken($code)) {
                return $code;
            }
        }

        throw new \RuntimeException('No free code could be drawn.');
    }
}
