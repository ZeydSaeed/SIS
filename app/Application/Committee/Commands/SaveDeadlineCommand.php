<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «موعد جديد» / «تعديل الموعد»: متى يُفتح الإدخال ومتى يُغلق ومتى تُسلَّم السجلات، لفترة أو مادة أو صف أو شعبة. */
final readonly class SaveDeadlineCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $actorId,
        public ?int $deadlineId,
        public ?int $committeeId,
        public string $title,
        public ?int $itemId,
        public ?int $subjectId,
        public ?int $classId,
        public ?int $sectionId,
        public ?string $opensAt,
        public string $closesAt,
        public ?string $submitBy,
        public ?string $note,
        public ?string $idempotencyKey,
    ) {}
}
