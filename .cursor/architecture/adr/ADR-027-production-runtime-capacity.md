# ADR-027: Production Runtime for the 45K Target — Multi-Worker PHP, Separate Database Host

**Status:** Accepted (owner, 2026-12-17 — PP-021)
**Date:** 2026-12-17
**Evidence:** [load-test-results.md](../load-test-results.md) Run 1 · rule `.cursor/rules/18-page-speed.mdc`
**Related:** [ADR-004](./ADR-004-redis.md) (Redis = cache/sessions/queue) · [capacity-planning-45k.md](../capacity-planning-45k.md) · [PERFORMANCE-BUDGET.md](../PERFORMANCE-BUDGET.md)

## Context

Run 1 (one school, 1,480 students, signed-in managers, Inertia visits, 1–3 s think time) on the owner's Windows PC
(4 logical CPUs shared by PostgreSQL, nginx, PHP and the load generator, Herd `php-cgi`):

| Users | Req/s | Median | P95 | Errors |
|---|---|---|---|---|
| 10 | 3.7 | 179 ms | 406 ms | 0 % |
| 25 | 5.9 | 1.03 s | 2.98 s | 0 % |
| 100 | 7.6 | 9.46 s | 11.55 s | 0 % |

The application is stable (no errors at 100 users) but the machine saturates at ~7 requests/s: CPU-bound. One page
costs ~130–200 ms under light load (framework start 23 ms; middleware 7 queries / ~3 ms; the rest the page's own SQL
and PHP). The 45K / 20-school target needs an order of magnitude more throughput than this machine gives.

## Decision

1. **Separate the tiers:** PostgreSQL on its own host (or at least its own reserved cores and memory); the web tier
   never competes with the database for CPU.
2. **Multi-worker PHP runtime:** Linux + nginx + **PHP-FPM** (`pm = static`, workers sized by cores and memory, see
   below). Herd / `php-cgi` stays a development tool on the owner's PC. Not a new framework: same Laravel app, same
   code; Octane / Swoole are **not** adopted (a long-lived worker model needs its own ADR — request-scoped state such
   as `SchoolContext`, the permission memo and the persistent-connection wipe were designed per request).
3. **Redis for cache, sessions and queue in production** (ADR-004). The `file` store on the owner's PC (PP-010) is a
   single-machine interim only.
4. **Production mode always:** `APP_ENV=production`, `APP_DEBUG=false`, `php artisan optimize` on every deploy,
   OPcache with `validate_timestamps=0` (code changes only through deploys, which reload PHP-FPM).
5. **Persistent DB connections** (PP-014, `DB_PERSISTENT=web`): one connection per PHP-FPM worker; PostgreSQL
   `max_connections` ≥ total workers + queue workers + admin margin.
6. **Capacity is proven, not assumed:** a release is ready for N schools only after `tests/load/authenticated-pages.js`
   meets PERFORMANCE-BUDGET on production-like hardware with production-shaped data (PP-023).

## Sizing (starting point — re-measure, do not trust the formula)

Measured cost ≈ 0.15 s of CPU per page visit. Staff think between clicks (Run 1: 1–3 s), so one busy CPU core serves
roughly 5–7 visits/s.

| Tier | Starting size for 20 schools | Why |
|---|---|---|
| Web (PHP-FPM) | 8 vCPU, 16 GB RAM | ~40–50 visits/s ≈ 150–250 simultaneously active staff |
| PHP-FPM | `pm = static`, `pm.max_children = 32` | ~2× cores (requests also wait on the database); ~80 MB each |
| Database | 8 vCPU, 32 GB RAM, SSD | 45K students × years of attendance; buffers hold the hot set |
| Redis | 1–2 GB, same network | sessions + cache + queue |

### PostgreSQL settings for a 32 GB / SSD host (factory values today: 128MB / 4MB / 4)

```ini
max_connections = 150            # 32 FPM workers + queue workers + admin; raise with workers
shared_buffers = 8GB             # ~25 % of RAM
effective_cache_size = 24GB      # ~75 % of RAM
work_mem = 16MB                  # per sort/hash node — × connections, keep modest
maintenance_work_mem = 1GB
random_page_cost = 1.1           # SSD
effective_io_concurrency = 200   # SSD
max_parallel_workers_per_gather = 2
checkpoint_completion_target = 0.9
max_wal_size = 4GB
shared_preload_libraries = 'pg_stat_statements'
log_min_duration_statement = 500 # log statements slower than 0.5 s
```

### PHP (production php.ini)

```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=32531
opcache.validate_timestamps=0
realpath_cache_size=4096K
realpath_cache_ttl=600
memory_limit=256M
```

## Alternatives Considered

| Alternative | Rejected Because |
|-------------|------------------|
| Keep the owner's PC (Herd) for 20 schools | Measured ceiling ~10 active users within budget |
| Laravel Octane / Swoole | Long-lived workers break per-request assumptions (school context, memos, connection wipe); needs its own ADR and audit |
| Bigger single box with DB + web together | DB and PHP compete for CPU — the exact Run 1 bottleneck |
| Cache whole pages | Pages are per user, per school and per permission; correctness first |

## Consequences

- A deploy runbook: `composer install --no-dev`, `npm run build`, `php artisan migrate --force`, `php artisan optimize`,
  reload PHP-FPM; never edit code on the server.
- Monitoring: `pg_stat_statements` top queries, PHP-FPM status (active / queue), P95 per page from the access log.
- The owner's PC remains the development and demo environment; its numbers are not the production capacity.
- **Review:** after the first production load test (PP-023 data) — adjust workers, `work_mem` and hardware from
  measurements, then record the version here.
