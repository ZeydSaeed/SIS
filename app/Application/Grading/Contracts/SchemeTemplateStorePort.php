<?php

namespace App\Application\Grading\Contracts;

/** The school's own scheme templates (grading.scheme_templates): the «البداية» choices besides the built-in ones. */
interface SchemeTemplateStorePort
{
    /** @return list<array{id: int, name: string, description: ?string, version: int, nodes: int, periods: int, updated_at: string}> active templates */
    public function list(int $schoolId): array;

    /** @return array{id: int, name: string, description: ?string, tree: list<array<string, mixed>>, settings: array<string, mixed>, version: int}|null */
    public function find(int $schoolId, int $id): ?array;

    public function nameTaken(int $schoolId, string $name, ?int $exceptId): bool;

    /**
     * @param  list<array<string, mixed>>  $tree
     * @param  array<string, mixed>  $settings
     */
    public function insert(int $schoolId, string $name, ?string $description, array $tree, array $settings, ?int $sourcePlanId, int $actorUserId): int;

    /**
     * @param  list<array<string, mixed>>|null  $tree  null = keep the tree (rename only)
     * @param  array<string, mixed>|null  $settings
     */
    public function update(int $id, string $name, ?string $description, ?array $tree, ?array $settings, ?int $sourcePlanId, int $actorUserId): void;

    /** @param  list<int>  $ids */
    public function archive(int $schoolId, array $ids, int $actorUserId): int;
}
