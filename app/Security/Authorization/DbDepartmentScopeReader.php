<?php

namespace App\Security\Authorization;

use App\Database\SchemaHelper;
use App\Security\Authorization\Contracts\DepartmentScopeReaderInterface;
use Illuminate\Support\Facades\DB;

/** `security.scopes` rows of type `department`, kept to the school's departments (PD-018). */
final class DbDepartmentScopeReader implements DepartmentScopeReaderInterface
{
    public function departmentsOf(int $userId, int $schoolId): ?array
    {
        $scopes = SchemaHelper::qualified('security', 'scopes');
        $bound = DB::table($scopes)->where('user_id', $userId)->where('scope_type', self::SCOPE_TYPE)->pluck('scope_id')
            ->map(static fn ($id): int => (int) $id)->all();
        if ($bound === [] || $this->isAdministrator($userId)) {
            return null;
        }
        $ids = DB::table(SchemaHelper::qualified('organization', 'departments').' as d')
            ->where('d.school_id', $schoolId)
            ->whereIn('d.id', $bound)
            ->orderBy('d.id')
            ->pluck('d.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_values($ids);
    }

    private function isAdministrator(int $userId): bool
    {
        return DB::table(SchemaHelper::qualified('security', 'user_roles').' as ur')
            ->join(SchemaHelper::qualified('security', 'roles').' as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('r.code', 'system_admin')
            ->where('r.is_active', true)
            ->where('ur.effective_from', '<=', now()->toDateString())
            ->where(static fn ($q) => $q->whereNull('ur.effective_to')->orWhere('ur.effective_to', '>=', now()->toDateString()))
            ->exists();
    }
}
