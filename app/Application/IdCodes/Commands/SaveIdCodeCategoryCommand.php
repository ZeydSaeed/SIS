<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;

/**
 * «الإعدادات» › a category of codes: its name, first letter (A–Z) and validity. `categoryId` null = add (the kind
 * is set once, at creation). A changed letter applies to new codes only — codes already issued keep theirs.
 */
final readonly class SaveIdCodeCategoryCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public ?int $categoryId,
        public int $kind,
        public string $name,
        public string $prefix,
        public ?string $roleCode,
        public int $validityMode,
        public ?int $validityValue,
        public bool $renewOnPromotion,
        public bool $active,
        public int $actorId,
        public string $idempotencyKey,
    ) {}
}
