<?php

namespace App\Application\Academic\Commands;

use App\Application\Contracts\Command;

/** «السنوات الدراسية» › «تعيين كسنة حالية»: this year becomes the one current year. */
final readonly class MakeAcademicYearCurrentCommand implements Command
{
    public function __construct(
        public int $academicYearId,
        public string $idempotencyKey,
    ) {}
}
