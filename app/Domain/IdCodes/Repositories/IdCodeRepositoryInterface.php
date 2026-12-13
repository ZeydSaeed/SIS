<?php

namespace App\Domain\IdCodes\Repositories;

use App\Domain\IdCodes\ValueObjects\IdCodeEndReason;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;

/**
 * «الأرقام التعريفية» writes: the categories (letter + validity), the issued codes (history, never deleted) and the
 * staff duties. Every method is bounded by the school.
 */
interface IdCodeRepositoryInterface
{
    /** @return array{id: int, kind: int, name: string, prefix: string, validity_mode: int, validity_value: ?int, renew_on_promotion: bool, status: int}|null */
    public function category(int $schoolId, int $categoryId): ?array;

    /** The school's active category for students or teachers. */
    public function activeCategoryForKind(int $schoolId, IdCodeKind $kind): ?array;

    public function prefixTaken(int $schoolId, string $prefix, ?int $exceptCategoryId): bool;

    public function kindTaken(int $schoolId, IdCodeKind $kind, ?int $exceptCategoryId): bool;

    /**
     * @param  array{kind: int, name: string, prefix: string, role_code: ?string, validity_mode: int, validity_value: ?int, renew_on_promotion: bool, status: int}  $fields
     */
    public function saveCategory(int $schoolId, ?int $categoryId, array $fields, int $actorId): int;

    /**
     * The holders of the school a bulk action covers, in id order.
     *
     * @param  'missing'|'expired'|'selected'|'all'  $target
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function holderIds(int $schoolId, IdCodeKind $kind, string $target, array $ids, string $today): array;

    /**
     * Locks one holder of the school (FOR UPDATE) and returns its code on record and its active code.
     *
     * @return array{holder_id: int, record_code: ?string, category_id: ?int, active: array{id: int, code: string}|null}|null
     */
    public function lockHolder(int $schoolId, IdCodeKind $kind, int $holderId): ?array;

    /** Whether a code is anyone's — issued before (even ended), or on a student's or a teacher's record. */
    public function codeTaken(string $code): bool;

    public function endCode(int $codeId, IdCodeEndReason $reason, ?int $actorId, string $at): void;

    /**
     * @param  array{school_id: int, category_id: int, holder_type: int, holder_id: int, code: string, previous_code: ?string, issued_year_id: ?int, valid_from: string, valid_until: ?string, issued_by: ?int, issued_at: string}  $row
     */
    public function insertCode(array $row): int;

    /** Writes the new active code on the student's / teacher's record (the teacher's account code follows). */
    public function writeRecordCode(int $schoolId, IdCodeKind $kind, int $holderId, string $code, ?string $oldCode, string $at): void;

    /** @return list<string> end dates of the given year and of the years starting after it, in order */
    public function yearEnds(?int $academicYearId): array;

    /** @param  'teacher'|'user'|'employee'  $personType */
    public function personInSchool(int $schoolId, string $personType, int $personId): bool;

    /** @param  array{school_id: int, category_id: int, assigned_year_id: int, teacher_id: ?int, user_id: ?int, employee_id: ?int, title: ?string, effective_from: string, created_by: int}  $row */
    public function addDuty(array $row): int;

    /** @return array{id: int, category_id: int, effective_to: ?string}|null */
    public function duty(int $schoolId, int $dutyId): ?array;

    public function openDutyExists(int $categoryId, string $personType, int $personId): bool;

    public function endDuty(int $schoolId, int $dutyId, string $date, int $actorId): void;

    /**
     * Active codes of the school whose time is over, with the reason.
     *
     * @return list<array{id: int, reason: IdCodeEndReason}>
     */
    public function dueForExpiry(int $schoolId, string $today): array;

    /** @return list<int> */
    public function schoolIds(): array;
}
