<?php

namespace App\Security\Context;

/**
 * The departments («الاختصاص / القسم») the signed-in user is bound to in the current school (PD-018, 2026-12-10): null =
 * not bound (the whole school, as before); a list = only these departments («رئيس القسم»). Set per request by
 * EnforceDepartmentScope; read by the pages that narrow their data to it.
 */
final class DepartmentScope
{
    /** @var list<int>|null */
    private ?array $ids = null;

    /** @param  list<int>|null  $ids */
    public function set(?array $ids): void
    {
        $this->ids = $ids;
    }

    /** @return list<int>|null */
    public function ids(): ?array
    {
        return $this->ids;
    }

    public function restricted(): bool
    {
        return $this->ids !== null;
    }

    /**
     * The departments a filter keeps: the asked ones inside the scope (all of the scope when none asked or none fits).
     *
     * @param  list<int>|null  $asked
     * @return list<int>|null
     */
    public function narrow(?array $asked): ?array
    {
        if ($this->ids === null) {
            return $asked;
        }
        $inside = array_values(array_intersect($asked ?? [], $this->ids));

        return $inside !== [] ? $inside : $this->ids;
    }
}
