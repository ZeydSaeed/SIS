<?php

namespace App\Domain\Exams\Repositories;

use App\Domain\Exams\Data\AssessmentPlanSnapshot;
use App\Domain\Exams\Data\PlanItemFields;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Data\PlanScope;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;

/** exams.assessment_plans / _items / _scopes of one school. Every method is school-scoped by its arguments. */
interface AssessmentPlanRepositoryInterface
{
    public function yearExists(int $academicYearId): bool;

    /** @return list<array{id: int, order: int}> the terms of a year in order */
    public function termsOfYear(int $academicYearId): array;

    public function codeTaken(int $schoolId, int $academicYearId, string $code): bool;

    public function insertPlan(int $schoolId, int $academicYearId, string $code, string $name, int $versionNo, ?int $basedOnPlanId, int $createdBy): int;

    public function lockPlan(int $planId, int $schoolId): ?AssessmentPlanSnapshot;

    /** «نظام الدرجات» settings of a draft plan (ADR-026). */
    public function updateSettings(int $planId, ?string $passScore, int $decimals, ?int $maxFailedSubjects, ?string $decisionCap): void;

    /** A plan is in use once a gradebook sheet, a grade, a run or a newer version refers to it. */
    public function planInUse(int $planId): bool;

    /** @return list<int> the items of the plan that have grades or gradebook sheets */
    public function usedItemIds(int $planId): array;

    /** Deletes a draft plan with its items and scopes (the database refuses any other status). */
    public function deletePlan(int $planId): void;

    public function renamePlan(int $planId, string $name, ?string $schemeType = null): void;

    public function setStatus(int $planId, AssessmentPlanStatus $status, ?string $effectiveFrom, ?string $effectiveTo): void;

    /** @return list<PlanItemSnapshot> */
    public function items(int $planId): array;

    public function insertItem(int $planId, int $schoolId, ?int $parentId, PlanItemFields $fields, int $sortOrder): int;

    public function updateItem(int $itemId, PlanItemFields $fields): void;

    /** «يُحسب من» and «الدرجة النهائية» of an item (after its ids are known: templates and copies). @param  list<int>|null  $sources */
    public function setLinks(int $itemId, ?array $sources, bool $isFinal): void;

    /** One final item per plan: every other item of the plan stops being final. */
    public function clearFinal(int $planId, int $exceptItemId): void;

    /** Removed items leave every «يُحسب من» list of the plan. @param  list<int>  $removedIds */
    public function pruneSources(int $planId, array $removedIds): void;

    public function moveItem(int $itemId, ?int $parentId, int $sortOrder): void;

    /** @param  list<int>  $itemIds */
    public function deleteItems(int $planId, array $itemIds): void;

    /** @return list<PlanScope> */
    public function scopes(int $planId): array;

    /** @param  list<PlanScope>  $scopes */
    public function replaceScopes(int $planId, int $schoolId, array $scopes): void;

    /**
     * Every id named by the scopes belongs to the school (classes and sections also to the year).
     *
     * @param  list<PlanScope>  $scopes
     */
    public function scopesBelong(int $schoolId, int $academicYearId, array $scopes): bool;

    public function termBelongs(int $termId, int $academicYearId): bool;

    public function examTypeBelongs(int $examTypeId, int $schoolId): bool;

    /** Locks the active plans of the school-year (so two activations cannot both pass the overlap check). */
    public function lockActivePlans(int $schoolId, int $academicYearId): void;

    public function activePlanOfCode(int $schoolId, int $academicYearId, string $code): ?AssessmentPlanSnapshot;

    public function draftOfCodeExists(int $schoolId, int $academicYearId, string $code): bool;

    public function maxVersion(int $schoolId, int $academicYearId, string $code): int;

    /**
     * Scopes of the active plans of a school-year, optionally without the plans of one code (a plan's own older version).
     *
     * @return list<array{planId: int, scope: PlanScope}>
     */
    public function activeScopes(int $schoolId, int $academicYearId, ?string $exceptCode = null): array;
}
