<?php

namespace App\Application\Grading\Contracts;

/** The school's own «نوع المكوّن» (category 1) and «نوع التقويم» (category 2) — codes >= 100, archived never deleted. */
interface GradingItemTypeStorePort
{
    /**
     * The school's active types (codes >= 100) and every override of a built-in type (codes < 100: renamed, or
     * hidden when archived), by category then name.
     *
     * @return list<array{id: int, category: int, code: int, name: string, status: int}>
     */
    public function list(int $schoolId): array;

    /** @return array{id: int, category: int, code: int, name: string, status: int}|null the override row of a built-in type */
    public function findCode(int $schoolId, int $category, int $code): ?array;

    public function insertWithStatus(int $schoolId, int $category, int $code, string $name, int $status, int $actorUserId): int;

    public function restore(int $schoolId, int $id, string $name, int $actorUserId): void;

    /** @return array{id: int, category: int, code: int, name: string}|null */
    public function find(int $schoolId, int $id): ?array;

    public function nameTaken(int $schoolId, int $category, string $name, ?int $exceptId): bool;

    /** The next free code of the category (>= 100). */
    public function nextCode(int $schoolId, int $category): int;

    public function insert(int $schoolId, int $category, int $code, string $name, int $actorUserId): int;

    public function rename(int $schoolId, int $id, string $name, int $actorUserId): void;

    public function archive(int $schoolId, int $id, int $actorUserId): void;
}
