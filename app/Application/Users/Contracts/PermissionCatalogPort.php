<?php

namespace App\Application\Users\Contracts;

/** The system's permission catalog, as the role editor needs it. */
interface PermissionCatalogPort
{
    /** @return list<string> every permission code */
    public function codes(): array;

    /**
     * The codes with the module permission each fine one needs to pass the policies.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function withBases(array $codes): array;
}
