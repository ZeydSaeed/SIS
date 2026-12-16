<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;

/**
 * «توليد الأرقام التعريفية» for holders of one kind: `missing` = everyone with no code at all (an older code on the
 * record stays as it is — PD-028; `selected` «للمحددين» replaces it), `expired` = everyone whose code ended, `selected` = the given
 * ids (a new code for each: the old one stops at once), `all` = everyone. Large runs go to the queue (`inline`
 * false); the queued run carries `inline` true.
 */
final readonly class IssueIdCodesCommand implements Command
{
    public const TARGETS = ['missing', 'expired', 'selected', 'all'];

    public function __construct(
        public int $schoolId,
        public int $kind,
        public string $target,
        /** @var list<int> */
        public array $ids,
        public ?int $academicYearId,
        public int $actorId,
        public string $idempotencyKey,
        public bool $inline = false,
    ) {}

    public function forQueue(): self
    {
        return new self($this->schoolId, $this->kind, $this->target, $this->ids, $this->academicYearId, $this->actorId, $this->idempotencyKey.':run', true);
    }
}
