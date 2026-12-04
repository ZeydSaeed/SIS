<?php

namespace App\Application\Grading\Support;

use App\Application\Grading\Contracts\DecisionStorePort;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\AdjustmentType;
use App\Domain\Grading\ValueObjects\DecisionStatus;
use App\Domain\Grading\ValueObjects\ExemptionMethod;
use App\Domain\Grading\ValueObjects\GradingAbility;

/**
 * Adjustments (decision marks, authorised additions, administrative corrections) and exemptions: proposed with a
 * reason and reference, decided by someone else (four eyes, also a DB CHECK); the original grade is never touched.
 */
final class DecisionService
{
    public const ADJUSTMENTS = 'adjustments';

    public const EXEMPTIONS = 'exemptions';

    public function __construct(
        private readonly DecisionStorePort $store,
        private readonly GradingAuthorityPort $authority,
    ) {}

    /** @param  array<string, mixed>  $input */
    public function proposeAdjustment(int $schoolId, array $input, int $actorUserId): array
    {
        $this->assertAbility($actorUserId, $schoolId, GradingAbility::Propose);
        $enrollment = $this->store->enrollment($schoolId, (int) ($input['enrollment_id'] ?? 0)) ?? throw GradingException::notFound();
        $type = AdjustmentType::tryFrom((int) ($input['adjustment_type'] ?? 0)) ?? throw GradingException::invalidInput();
        $amount = self::amount($input['amount'] ?? null);

        $id = $this->store->insertAdjustment([
            'school_id' => $schoolId,
            'academic_year_id' => $enrollment['academic_year_id'],
            'enrollment_id' => $enrollment['enrollment_id'],
            'student_id' => $enrollment['student_id'],
            'subject_id' => (int) ($input['subject_id'] ?? 0),
            'adjustment_type' => $type->value,
            'amount' => $amount,
            'reason' => self::reason($input['reason'] ?? null),
            'reference' => self::text($input['reference'] ?? null, 200),
            'authority' => self::text($input['authority'] ?? null, 200),
            'requested_by' => $actorUserId,
        ]);

        return ['id' => $id];
    }

    /** @param  array<string, mixed>  $input */
    public function proposeExemption(int $schoolId, array $input, int $actorUserId): array
    {
        $this->assertAbility($actorUserId, $schoolId, GradingAbility::Propose);
        $method = ExemptionMethod::tryFrom((int) ($input['method'] ?? 0)) ?? throw GradingException::invalidInput();
        $score = null;
        if ($method === ExemptionMethod::FixedScore) {
            $raw = trim((string) ($input['score'] ?? ''));
            if (preg_match('/^\d{1,4}(\.\d{1,2})?$/', $raw) !== 1) {
                throw GradingException::invalidMark();
            }
            $score = bcadd($raw, '0', 2);
        }
        $enrollmentId = isset($input['enrollment_id']) && $input['enrollment_id'] !== null ? (int) $input['enrollment_id'] : null;
        $yearId = (int) ($input['academic_year_id'] ?? 0);
        if ($enrollmentId !== null) {
            $enrollment = $this->store->enrollment($schoolId, $enrollmentId) ?? throw GradingException::notFound();
            $yearId = $enrollment['academic_year_id'];
        }
        if ($yearId === 0) {
            throw GradingException::invalidInput();
        }

        $id = $this->store->insertExemption([
            'school_id' => $schoolId,
            'academic_year_id' => $yearId,
            'enrollment_id' => $enrollmentId,
            'department_id' => $enrollmentId === null ? self::optionalId($input['department_id'] ?? null) : null,
            'class_id' => $enrollmentId === null ? self::optionalId($input['class_id'] ?? null) : null,
            'section_id' => $enrollmentId === null ? self::optionalId($input['section_id'] ?? null) : null,
            'subject_id' => (int) ($input['subject_id'] ?? 0),
            'method' => $method->value,
            'score' => $score,
            'reason' => self::reason($input['reason'] ?? null),
            'reference' => self::text($input['reference'] ?? null, 200),
            'requested_by' => $actorUserId,
        ]);

        return ['id' => $id];
    }

    public function decide(string $table, int $schoolId, int $id, DecisionStatus $to, ?string $note, int $actorUserId): array
    {
        $row = $this->store->lockDecision($table, $id, $schoolId) ?? throw GradingException::notFound();
        $from = DecisionStatus::from($row['status']);
        if (! $from->canBecome($to)) {
            throw GradingException::decisionNotAllowed();
        }
        // Cancelling one's own proposal is allowed; approving or rejecting needs someone else with grades.review.decide.
        $cancelOwn = $to === DecisionStatus::Cancelled && $from === DecisionStatus::Proposed && $row['requested_by'] === $actorUserId;
        if (! $cancelOwn) {
            $this->assertAbility($actorUserId, $schoolId, GradingAbility::Decide);
            if ($to !== DecisionStatus::Cancelled && $row['requested_by'] === $actorUserId) {
                throw GradingException::ownDecision();
            }
        }
        $this->store->decide($table, $id, $to, $actorUserId, self::text($note, 500));

        return ['id' => $id, 'status' => $to->value];
    }

    private function assertAbility(int $userId, int $schoolId, GradingAbility $ability): void
    {
        if (! $this->authority->allows($userId, $schoolId, $ability)) {
            throw GradingException::forbidden();
        }
    }

    private static function amount(mixed $raw): string
    {
        $value = trim((string) $raw);
        if (preg_match('/^-?\d{1,3}(\.\d{1,2})?$/', $value) !== 1) {
            throw GradingException::invalidAmount();
        }
        $amount = bcadd($value, '0', 2);
        if (bccomp($amount, '0', 2) === 0 || bccomp($amount, '100', 2) > 0 || bccomp($amount, '-100', 2) < 0) {
            throw GradingException::invalidAmount();
        }

        return $amount;
    }

    private static function reason(mixed $raw): string
    {
        $value = trim((string) $raw);
        if ($value === '' || mb_strlen($value) > 500) {
            throw GradingException::reasonRequired();
        }

        return $value;
    }

    private static function text(mixed $raw, int $max): ?string
    {
        $value = trim((string) $raw);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function optionalId(mixed $raw): ?int
    {
        return $raw === null || $raw === '' || (int) $raw === 0 ? null : (int) $raw;
    }
}
