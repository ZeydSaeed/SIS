<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «تدقيق السجل»: حكم اللجنة على سجلات الدرجات المحددة (مطابق / يحتاج تصحيحًا) مع الملاحظة. */
final readonly class RecordSheetAuditsCommand implements Command
{
    /**
     * @param  list<int>  $sheetIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $sheetIds,
        public ?int $committeeId,
        public int $verdict,
        public ?string $note,
        public ?string $idempotencyKey,
    ) {}
}
