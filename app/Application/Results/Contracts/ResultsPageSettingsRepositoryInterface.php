<?php

namespace App\Application\Results\Contracts;

/** Stored «النتائج» page settings (results.page_settings + its history). */
interface ResultsPageSettingsRepositoryInterface
{
    /** @return array{id: int, settings: array<string, mixed>, version: int}|null */
    public function find(int $schoolId, int $academicYearId, string $page, bool $lock = false): ?array;

    /** @param  array<string, mixed>  $settings */
    public function insert(int $schoolId, int $academicYearId, string $page, array $settings, int $actorUserId): int;

    /** @param  array<string, mixed>  $settings */
    public function update(int $id, array $settings, int $version, int $actorUserId): void;

    /** @param  array<string, mixed>  $settings */
    public function addEvent(int $settingId, int $schoolId, string $page, int $version, array $settings, int $actorUserId): void;

    /** @return array<string, string> page → last saved at */
    public function savedAt(int $schoolId, int $academicYearId): array;
}
