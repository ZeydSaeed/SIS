<?php

namespace App\Infrastructure\Users;

use App\Application\Users\Contracts\UsersReadPort;
use App\Database\SchemaHelper;
use App\Security\Authorization\PermissionCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DbUsersReadAdapter implements UsersReadPort
{
    /** Role kinds on the page: the administrator, the job roles, the module bundles, the roles made on the page. */
    public const KIND_ADMIN = 1;

    public const KIND_JOB = 2;

    public const KIND_BUNDLE = 3;

    public const KIND_CUSTOM = 4;

    private function t(string $schema, string $table): string
    {
        return SchemaHelper::qualified($schema, $table);
    }

    /** The accounts of the school: a role in it, a teacher record in it, or not placed anywhere yet. */
    private function schoolUsers(int $schoolId): Builder
    {
        return DB::table('users as u')->where(function ($q) use ($schoolId): void {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from($this->t('security', 'user_roles').' as ur')
                ->whereColumn('ur.user_id', 'u.id')->where('ur.school_id', $schoolId))
                ->orWhereExists(fn ($s) => $s->selectRaw('1')->from($this->t('teachers', 'teachers').' as t')
                    ->join($this->t('teachers', 'teacher_schools').' as ts', 'ts.teacher_id', '=', 't.id')
                    ->whereColumn('t.user_id', 'u.id')->where('ts.school_id', $schoolId))
                ->orWhere(fn ($n) => $n
                    ->whereNotExists(fn ($s) => $s->selectRaw('1')->from($this->t('security', 'user_roles').' as ur2')->whereColumn('ur2.user_id', 'u.id'))
                    ->whereNotExists(fn ($s) => $s->selectRaw('1')->from($this->t('teachers', 'teachers').' as t2')->whereColumn('t2.user_id', 'u.id')));
        });
    }

    private function inForce(Builder $q, string $alias): Builder
    {
        $today = now()->toDateString();

        return $q->where("{$alias}.effective_from", '<=', $today)
            ->where(fn ($w) => $w->whereNull("{$alias}.effective_to")->orWhere("{$alias}.effective_to", '>=', $today));
    }

    public function overview(int $schoolId): array
    {
        $users = $this->schoolUsers($schoolId)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE u.status = 1) AS active')
            ->selectRaw('COUNT(*) FILTER (WHERE u.status = 2) AS inactive')
            ->selectRaw('COUNT(*) FILTER (WHERE u.must_change_password) AS must_change')
            ->selectRaw('COUNT(*) FILTER (WHERE u.last_login_at IS NULL) AS never_signed_in')
            ->first();
        $teachers = DB::table($this->t('teachers', 'teachers').' as t')
            ->whereExists(fn ($s) => $s->selectRaw('1')->from($this->t('teachers', 'teacher_schools').' as ts')->whereColumn('ts.teacher_id', 't.id')->where('ts.school_id', $schoolId))
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(t.user_id) AS with_account')
            ->first();
        $roles = DB::table($this->t('security', 'roles'))
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE is_active) AS active')
            ->selectRaw('COUNT(*) FILTER (WHERE NOT is_system) AS custom')
            ->first();
        $week = DB::table($this->t('security', 'security_audit_logs'))
            ->where(fn ($q) => $q->where('action', 'like', 'users.%')->orWhere('action', 'like', 'security.%'))
            ->where(fn ($q) => $q->where('school_id', $schoolId)->orWhereNull('school_id'))
            ->where('occurred_at', '>=', now()->subDays(7))
            ->count();

        return [
            'users' => (int) ($users->total ?? 0),
            'active' => (int) ($users->active ?? 0),
            'inactive' => (int) ($users->inactive ?? 0),
            'must_change' => (int) ($users->must_change ?? 0),
            'never_signed_in' => (int) ($users->never_signed_in ?? 0),
            'teachers' => (int) ($teachers->total ?? 0),
            'teachers_with_account' => (int) ($teachers->with_account ?? 0),
            'roles' => (int) ($roles->total ?? 0),
            'roles_active' => (int) ($roles->active ?? 0),
            'roles_custom' => (int) ($roles->custom ?? 0),
            'permissions' => count(PermissionCatalog::codes()),
            'sensitive' => count(PermissionCatalog::SENSITIVE),
            'events_week' => $week,
        ];
    }

    public function users(int $schoolId, array $filters, int $page, int $perPage): array
    {
        $q = $this->schoolUsers($schoolId)
            ->leftJoin($this->t('teachers', 'teachers').' as tt', 'tt.user_id', '=', 'u.id');
        $statuses = $filters['status'] ?? null;
        if ($statuses !== null && $statuses !== []) {
            $q->whereIn('u.status', $statuses);
        }
        $kinds = $filters['kind'] ?? null;
        if ($kinds !== null && count($kinds) === 1) {
            $kinds[0] === 1 ? $q->whereNotNull('tt.id') : $q->whereNull('tt.id');
        }
        $roleIds = $filters['role_id'] ?? null;
        if ($roleIds !== null && $roleIds !== []) {
            $q->whereExists(fn ($s) => $this->inForce($s->selectRaw('1')->from($this->t('security', 'user_roles').' as fr')
                ->whereColumn('fr.user_id', 'u.id')->whereIn('fr.role_id', $roleIds)
                ->where(fn ($w) => $w->where('fr.school_id', $schoolId)->orWhereNull('fr.school_id')), 'fr'));
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(u.name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(u.username) LIKE ?', [$like])
                ->orWhereRaw('LOWER(u.email) LIKE ?', [$like])
                ->orWhereRaw('LOWER(u.staff_code) LIKE ?', [$like])
                ->orWhere('u.phone', 'like', '%'.$search.'%'));
        }
        $total = (clone $q)->count('u.id');
        $rows = $q->orderBy('u.name')->orderBy('u.id')
            ->offset(($page - 1) * $perPage)->limit($perPage)
            ->get(['u.id', 'u.name', 'u.username', 'u.email', 'u.phone', 'u.staff_code', 'u.status', 'u.must_change_password', 'u.last_login_at', 'u.created_at',
                'tt.id as teacher_id', 'tt.full_name as teacher_name', 'tt.employee_code as teacher_code']);

        $ids = $rows->pluck('id')->map(static fn ($id): int => (int) $id)->pipe(static fn ($c): array => array_values($c->all()));
        $roles = [];
        if ($ids !== []) {
            $assignments = $this->inForce(DB::table($this->t('security', 'user_roles').' as ur')
                ->join($this->t('security', 'roles').' as r', 'r.id', '=', 'ur.role_id')
                ->whereIn('ur.user_id', $ids)
                ->where(fn ($w) => $w->where('ur.school_id', $schoolId)->orWhereNull('ur.school_id')), 'ur')
                ->orderBy('r.name')
                ->get(['ur.id', 'ur.user_id', 'ur.role_id', 'r.name', 'r.is_active', 'ur.school_id', 'ur.effective_from']);
            foreach ($assignments as $a) {
                $roles[(int) $a->user_id][] = [
                    'id' => (int) $a->id,
                    'role_id' => (int) $a->role_id,
                    'name' => (string) $a->name,
                    'active' => (bool) $a->is_active,
                    'all_schools' => $a->school_id === null,
                    'from' => (string) $a->effective_from,
                ];
            }
        }

        // «الأقسام» (PD-018): the departments of the school each account is bound to.
        $departments = [];
        if ($ids !== []) {
            foreach (DB::table($this->t('security', 'scopes').' as sc')
                ->join($this->t('organization', 'departments').' as d', 'd.id', '=', 'sc.scope_id')
                ->leftJoin($this->t('organization', 'branches').' as b', 'b.id', '=', 'd.branch_id')
                ->whereIn('sc.user_id', $ids)->where('sc.scope_type', 'department')->where('d.school_id', $schoolId)
                ->orderBy('b.name')->orderBy('d.name')
                ->get(['sc.user_id', 'd.id', 'd.name', 'b.name as branch']) as $d) {
                $departments[(int) $d->user_id][] = ['id' => (int) $d->id, 'name' => (string) $d->name, 'branch' => (string) ($d->branch ?? '')];
            }
        }

        return [
            'total' => $total,
            'rows' => $rows->map(static fn ($u): array => [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'phone' => $u->phone,
                'staff_code' => $u->staff_code,
                'status' => (int) $u->status,
                'must_change_password' => (bool) $u->must_change_password,
                'last_login_at' => $u->last_login_at === null ? null : substr((string) $u->last_login_at, 0, 16),
                'created_at' => $u->created_at === null ? null : substr((string) $u->created_at, 0, 10),
                'teacher' => $u->teacher_id === null ? null : ['id' => (int) $u->teacher_id, 'name' => (string) $u->teacher_name, 'code' => (string) $u->teacher_code],
                'roles' => $roles[(int) $u->id] ?? [],
                'departments' => $departments[(int) $u->id] ?? [],
            ])->pipe(static fn ($c): array => array_values($c->all())),
        ];
    }

    public function departments(int $schoolId): array
    {
        return DB::table($this->t('organization', 'departments').' as d')
            ->leftJoin($this->t('organization', 'branches').' as b', 'b.id', '=', 'd.branch_id')
            ->where('d.school_id', $schoolId)->where('d.status', 1)
            ->orderBy('b.name')->orderBy('d.name')
            ->get(['d.id', 'd.name', 'b.id as branch_id', 'b.name as branch'])
            ->map(static fn (object $d): array => ['id' => (int) $d->id, 'name' => (string) $d->name, 'branch_id' => (int) ($d->branch_id ?? 0), 'branch' => (string) ($d->branch ?? '')])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function roles(int $schoolId): array
    {
        $holders = $this->inForce(DB::table($this->t('security', 'user_roles').' as ur')
            ->where(fn ($w) => $w->where('ur.school_id', $schoolId)->orWhereNull('ur.school_id')), 'ur')
            ->groupBy('ur.role_id')
            ->selectRaw('ur.role_id, COUNT(DISTINCT ur.user_id) AS n')
            ->pluck('n', 'role_id');
        $counts = DB::table($this->t('security', 'role_permissions').' as rp')
            ->join($this->t('security', 'permissions').' as p', 'p.id', '=', 'rp.permission_id')
            ->groupBy('rp.role_id')
            ->selectRaw('rp.role_id, COUNT(*) AS n')
            ->selectRaw('COUNT(*) FILTER (WHERE p.code IN ('.implode(',', array_fill(0, count(PermissionCatalog::SENSITIVE), '?')).')) AS sensitive', PermissionCatalog::SENSITIVE)
            ->get()
            ->keyBy('role_id');

        return DB::table($this->t('security', 'roles'))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'description', 'is_system', 'is_active', 'updated_at'])
            ->map(static function ($r) use ($holders, $counts): array {
                $code = (string) $r->code;
                $kind = $code === 'system_admin' ? self::KIND_ADMIN
                    : (isset(PermissionCatalog::JOB_ROLES[$code]) ? self::KIND_JOB
                        : ((bool) $r->is_system ? self::KIND_BUNDLE : self::KIND_CUSTOM));

                return [
                    'id' => (int) $r->id,
                    'code' => $code,
                    'name' => (string) $r->name,
                    'description' => $r->description ?? (PermissionCatalog::JOB_ROLES[$code][1] ?? null),
                    'kind' => $kind,
                    'active' => (bool) $r->is_active,
                    'users' => (int) ($holders[$r->id] ?? 0),
                    'permissions' => (int) ($counts[$r->id]->n ?? 0),
                    'sensitive' => (int) ($counts[$r->id]->sensitive ?? 0),
                    'updated_at' => $r->updated_at === null ? null : substr((string) $r->updated_at, 0, 10),
                ];
            })
            // The administrator, the job roles (in the catalog's order), the made roles, then the module bundles.
            ->sortBy(static fn (array $r): array => [
                [self::KIND_ADMIN => 0, self::KIND_JOB => 1, self::KIND_CUSTOM => 2, self::KIND_BUNDLE => 3][$r['kind']],
                $r['kind'] === self::KIND_JOB ? array_search($r['code'], array_keys(PermissionCatalog::JOB_ROLES), true) : 0,
                $r['name'],
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function rolePermissions(int $roleId): array
    {
        return DB::table($this->t('security', 'role_permissions').' as rp')
            ->join($this->t('security', 'permissions').' as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $roleId)
            ->pluck('p.code')
            ->map(static fn ($c): string => (string) $c)
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function catalog(): array
    {
        $held = DB::table($this->t('security', 'role_permissions').' as rp')
            ->join($this->t('security', 'permissions').' as p', 'p.id', '=', 'rp.permission_id')
            ->join($this->t('security', 'roles').' as r', 'r.id', '=', 'rp.role_id')
            ->where('r.is_active', true)
            ->groupBy('p.code')
            ->selectRaw('p.code, COUNT(*) AS n')
            ->pluck('n', 'code');
        $modules = [];
        foreach (PermissionCatalog::MODULES as $key => [$ar, , $icon]) {
            $modules[] = ['key' => $key, 'name' => $ar, 'icon' => $icon];
        }
        $routes = [];
        foreach (PermissionCatalog::ROUTES as $pattern => $code) {
            $routes[$code] = ($routes[$code] ?? 0) + 1;
        }

        return [
            'modules' => $modules,
            'permissions' => array_map(static fn (array $d): array => $d + [
                'roles' => (int) ($held[$d['code']] ?? 0),
                'routes' => $routes[$d['code']] ?? 0,
            ], PermissionCatalog::definitions()),
        ];
    }

    public function teachers(int $schoolId, array $filters): array
    {
        $q = DB::table($this->t('teachers', 'teachers').' as t')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->whereExists(fn ($s) => $s->selectRaw('1')->from($this->t('teachers', 'teacher_schools').' as ts')->whereColumn('ts.teacher_id', 't.id')->where('ts.school_id', $schoolId));
        $account = $filters['account'] ?? null;
        if ($account !== null && count($account) === 1) {
            $account[0] === 1 ? $q->whereNotNull('t.user_id') : $q->whereNull('t.user_id');
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(t.full_name) LIKE ?', [$like])->orWhereRaw('LOWER(t.employee_code) LIKE ?', [$like]));
        }

        return $q->orderBy('t.full_name')->orderBy('t.id')
            ->get(['t.id', 't.employee_code', 't.full_name', 't.first_name', 't.last_name', 't.specialization_field', 't.status',
                'u.id as user_id', 'u.username', 'u.status as user_status', 'u.last_login_at'])
            ->map(static fn ($t): array => [
                'id' => (int) $t->id,
                'code' => $t->employee_code,
                'name' => trim((string) ($t->full_name ?: trim($t->first_name.' '.$t->last_name))),
                'specialization' => $t->specialization_field,
                'status' => (int) $t->status,
                'user_id' => $t->user_id === null ? null : (int) $t->user_id,
                'username' => $t->username,
                'user_status' => $t->user_status === null ? null : (int) $t->user_status,
                'last_login_at' => $t->last_login_at === null ? null : substr((string) $t->last_login_at, 0, 16),
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function activity(int $schoolId, array $filters, int $page, int $perPage): array
    {
        $q = DB::table($this->t('security', 'security_audit_logs').' as l')
            ->leftJoin('users as a', 'a.id', '=', 'l.actor_id')
            ->where(fn ($w) => $w->where('l.school_id', $schoolId)->orWhereNull('l.school_id'));
        $kinds = $filters['kind'] ?? null;
        $q->where(function ($w) use ($kinds): void {
            $all = $kinds === null || $kinds === [];
            if ($all || in_array(1, $kinds, true)) {
                $w->orWhere('l.action', 'like', 'users.web.account%');
            }
            if ($all || in_array(2, $kinds, true)) {
                $w->orWhere('l.action', 'like', 'users.web.role%')->orWhere('l.action', 'like', 'security.role%');
            }
            if ($all || in_array(3, $kinds, true)) {
                $w->orWhere('l.action', 'security.route_permission');
            }
            if ($all || in_array(4, $kinds, true)) {
                $w->orWhere('l.action', 'like', 'users.web.teacher%');
            }
        });
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(a.name) LIKE ?', [$like])->orWhereRaw('LOWER(l.action) LIKE ?', [$like])->orWhereRaw('LOWER(l.target_id) LIKE ?', [$like]));
        }
        $total = (clone $q)->count('l.id');
        $rows = $q->orderByDesc('l.occurred_at')->orderByDesc('l.id')
            ->offset(($page - 1) * $perPage)->limit($perPage)
            ->get(['l.id', 'l.occurred_at', 'l.action', 'l.result', 'l.target_type', 'l.target_id', 'l.metadata', 'a.name as actor']);

        return [
            'total' => $total,
            'rows' => $rows->map(static function ($l): array {
                $meta = is_string($l->metadata) ? (json_decode($l->metadata, true) ?: []) : (array) $l->metadata;

                return [
                    'id' => (int) $l->id,
                    'at' => substr((string) $l->occurred_at, 0, 16),
                    'action' => (string) $l->action,
                    'result' => (string) $l->result,
                    'target' => trim(($l->target_type ?? '').':'.($l->target_id ?? ''), ':'),
                    'actor' => $l->actor,
                    'permission' => isset($meta['permission']) ? (string) $meta['permission'] : null,
                    'count' => isset($meta['count']) ? (int) $meta['count'] : null,
                ];
            })->pipe(static fn ($c): array => array_values($c->all())),
        ];
    }
}
