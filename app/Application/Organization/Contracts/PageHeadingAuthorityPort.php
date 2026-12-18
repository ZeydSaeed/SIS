<?php

namespace App\Application\Organization\Contracts;

/** Who may change the school's page heading: `organization.heading.manage`, in the request's school, inside the user's scope. */
interface PageHeadingAuthorityPort
{
    public function canEdit(int $userId, int $schoolId): bool;
}
