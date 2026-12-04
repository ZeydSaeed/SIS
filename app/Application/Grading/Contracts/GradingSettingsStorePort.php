<?php

namespace App\Application\Grading\Contracts;

/** Settings of the «نظام الدرجات» pages per school, year and key (e.g. `format`). */
interface GradingSettingsStorePort
{
    /** @return array{settings: array<string, mixed>, version: int}|null */
    public function find(int $schoolId, int $academicYearId, string $key): ?array;

    /** Stores the settings; returns the new version. */
    public function put(int $schoolId, int $academicYearId, string $key, array $settings, int $actorUserId): int;
}
