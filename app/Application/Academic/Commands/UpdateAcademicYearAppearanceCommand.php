<?php

namespace App\Application\Academic\Commands;

use App\Application\Contracts\Command;

/** «السنوات الدراسية» › «تلوين»: the abbreviation and colour of one or several years (null clears). */
final readonly class UpdateAcademicYearAppearanceCommand implements Command
{
    public function __construct(
        /** @var list<int> */
        public array $academicYearIds,
        public ?string $abbreviation,
        public ?int $colorHue,
        public string $idempotencyKey,
    ) {}
}
