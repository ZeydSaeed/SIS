<?php

namespace App\Application\IdCodes\Contracts;

/** Runs work with the school's context set (row-level security), for runs outside a request. */
interface SchoolScopeRunner
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(int $schoolId, callable $callback): mixed;
}
