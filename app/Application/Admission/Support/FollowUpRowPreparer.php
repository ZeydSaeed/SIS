<?php

namespace App\Application\Admission\Support;

use App\Domain\Admission\Data\UpdateApplicationFollowUpData;
use App\Domain\Admission\Exceptions\ApplicationNotFoundException;
use App\Domain\Admission\Repositories\AdmissionRepositoryInterface;
use App\Domain\Admission\Services\ApplicantDisplayNameParser;
use App\Domain\Admission\ValueObjects\ApplicationStatus;
use DomainException;

/**
 * «متابعة الطلبات»: one follow-up row checked and made ready to save — the application of the school, its name
 * (the typed full name, else the stored parts) and a rejection / withdrawal reason only for that status, required.
 */
final class FollowUpRowPreparer
{
    public function __construct(
        private readonly AdmissionRepositoryInterface $admission,
        private readonly ApplicantDisplayNameParser $nameParser,
    ) {}

    /** @param  array<string, mixed>  $update */
    public function prepare(array $update, int $schoolId): UpdateApplicationFollowUpData
    {
        $applicationId = (int) $update['application_id'];
        $application = $this->admission->findApplicationForSchool($applicationId, $schoolId);
        if ($application === null) {
            throw ApplicationNotFoundException::forId($applicationId);
        }

        $status = (int) $application['status'];
        $fullName = isset($update['full_name']) ? trim((string) $update['full_name']) : null;
        if ($fullName === null || $fullName === '') {
            $fullName = trim(implode(' ', array_filter([
                (string) $application['first_name'],
                $application['father_name'] ?? null,
                $application['grandfather_name'] ?? null,
                $application['great_grandfather_name'] ?? null,
                (string) $application['last_name'],
            ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));
        }

        $nameParts = $this->nameParser->parse($fullName);

        $updateRejection = (bool) ($update['update_rejection_reason'] ?? false);
        $updateWithdrawal = (bool) ($update['update_withdrawal_reason'] ?? false);

        if ($updateRejection && $status !== ApplicationStatus::Rejected->value) {
            throw new DomainException('Rejection reason can only be updated for rejected applications.');
        }

        if ($updateWithdrawal && $status !== ApplicationStatus::Withdrawn->value) {
            throw new DomainException('Withdrawal reason can only be updated for withdrawn applications.');
        }

        $rejectionReason = $updateRejection
            ? $this->nullableTrim($update['rejection_reason'] ?? null)
            : null;
        $withdrawalReason = $updateWithdrawal
            ? $this->nullableTrim($update['withdrawal_reason'] ?? null)
            : null;

        if ($updateRejection && ($rejectionReason === null || $rejectionReason === '')) {
            throw new DomainException('Rejection reason is required for rejected applications.');
        }

        if ($updateWithdrawal && ($withdrawalReason === null || $withdrawalReason === '')) {
            throw new DomainException('Withdrawal reason is required for withdrawn applications.');
        }

        return new UpdateApplicationFollowUpData(
            applicationId: $applicationId,
            firstName: $nameParts['first_name'],
            fatherName: $nameParts['father_name'],
            grandfatherName: $nameParts['grandfather_name'],
            greatGrandfatherName: $nameParts['great_grandfather_name'],
            lastName: $nameParts['last_name'],
            rejectionReason: $rejectionReason,
            withdrawalReason: $withdrawalReason,
            updateRejectionReason: $updateRejection,
            updateWithdrawalReason: $updateWithdrawal,
        );
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
