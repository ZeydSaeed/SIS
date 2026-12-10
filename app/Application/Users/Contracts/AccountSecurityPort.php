<?php

namespace App\Application\Users\Contracts;

/** Password hashing and the access caches of the accounts (permissions and schools are cached per user). */
interface AccountSecurityPort
{
    public function hash(string $password): string;

    /** @param  list<int>  $userIds */
    public function forgetAccess(array $userIds): void;
}
