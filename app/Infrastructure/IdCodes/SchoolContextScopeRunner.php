<?php

namespace App\Infrastructure\IdCodes;

use App\Application\IdCodes\Contracts\SchoolScopeRunner;
use App\Security\Context\SchoolContextScope;

final class SchoolContextScopeRunner implements SchoolScopeRunner
{
    public function __construct(
        private readonly SchoolContextScope $scope,
    ) {}

    public function run(int $schoolId, callable $callback): mixed
    {
        return $this->scope->run($schoolId, $callback);
    }
}
