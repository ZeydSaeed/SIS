<?php

namespace App\Domain\Portal\ValueObjects;

/**
 * A portal link restricted to a group (PD-040): branch, specialization, class and/or section. Only a holder placed in
 * that group this year opens the portal through it (a student by their enrollment, a teacher by a teaching
 * assignment there). Empty = the school's general link. Carried in the link as `?b=&d=&c=&s=`.
 */
final readonly class PortalScope
{
    private function __construct(
        public ?int $branchId,
        public ?int $departmentId,
        public ?int $classId,
        public ?int $sectionId,
    ) {}

    public static function none(): self
    {
        return new self(null, null, null, null);
    }

    /** @param  array<string, mixed>  $query  the link's query (`b`, `d`, `c`, `s`); anything else is ignored */
    public static function fromQuery(array $query): self
    {
        $id = static fn (string $key): ?int => isset($query[$key]) && is_numeric($query[$key]) && (int) $query[$key] > 0 ? (int) $query[$key] : null;

        return new self($id('b'), $id('d'), $id('c'), $id('s'));
    }

    public function isEmpty(): bool
    {
        return $this->branchId === null && $this->departmentId === null && $this->classId === null && $this->sectionId === null;
    }

    /** @return array<string, int> the link's query, in a stable order */
    public function toQuery(): array
    {
        return array_filter(['b' => $this->branchId, 'd' => $this->departmentId, 'c' => $this->classId, 's' => $this->sectionId],
            static fn (?int $v): bool => $v !== null);
    }
}
