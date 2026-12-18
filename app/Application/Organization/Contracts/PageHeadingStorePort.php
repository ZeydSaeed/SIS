<?php

namespace App\Application\Organization\Contracts;

/** «ترويسة الصفحات»: the school's one page heading (organization.page_settings, key `page_heading`). */
interface PageHeadingStorePort
{
    /**
     * The stored heading and its version, or null when the school has none yet (the pages show the default).
     * Read once per request (memo), dropped when this request saves a new one.
     *
     * @return array{settings: array<string, mixed>, version: int}|null
     */
    public function find(int $schoolId): ?array;

    /**
     * Replace the heading (version + 1, or 1 on the first save).
     *
     * @param  array<string, mixed>  $settings  a template already normalized
     * @return int the new version
     */
    public function put(int $schoolId, array $settings, int $actorUserId): int;
}
