<?php

namespace App\Domain\Grading\Data;

use App\Domain\Grading\ValueObjects\MarkState;

/** One entered mark: its state and, when scored, the score as a two-place decimal string. */
final readonly class Mark
{
    public function __construct(
        public MarkState $state,
        public ?string $score,
        /** The official grade row it was read from (for the calculation trace), when stored. */
        public ?int $gradeId = null,
    ) {}

    public static function missing(): self
    {
        return new self(MarkState::Missing, null);
    }

    public function display(): string
    {
        return match ($this->state) {
            MarkState::Scored => (string) $this->score,
            MarkState::Absent => 'غ',
            MarkState::Excused => 'م',
            MarkState::Missing => '',
        };
    }

    public function sameAs(self $other): bool
    {
        return $this->state === $other->state
            && ($this->score === null ? $other->score === null : $other->score !== null && bccomp($this->score, $other->score, 2) === 0);
    }
}
