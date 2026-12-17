# Load Test Results — Template

> **Scenario:** 45K students, 20 schools, 900 sections  
> **Environment:** Staging (must mirror production hardware)  
> **Reference:** [capacity-planning.md](./capacity-planning.md) · [capacity-planning-45k.md](./capacity-planning-45k.md) (baseline)

## Test Environment

| Item | Value |
|------|-------|
| Date | _not yet run_ |
| PostgreSQL | _version_ |
| Hardware | _spec_ |
| Data volume | _enrollments / attendance rows_ |
| Tool | _k6 / Artillery / Laravel Dusk_ |

## Results

| # | Scenario | Concurrent | P50 | P95 | P99 | Pass? | Notes |
|---|----------|-----------|-----|-----|-----|-------|-------|
| 1 | Login | 500 | — | — | — | ⏳ | Target P95 < 500ms |
| 2 | Student search | 200 | — | — | — | ⏳ | Target P95 < 200ms |
| 3 | Attendance batch (50 students) | 900 | — | — | — | ⏳ | All complete < 2s |
| 4 | 45K bulk attendance insert | 1 job | — | — | — | ⏳ | Target < 60s |
| 5 | School dashboard | 20 | — | — | — | ⏳ | Target P95 < 1s |
| 6 | Directorate dashboard | 5 | — | — | — | ⏳ | Target P95 < 3s |
| 7 | Stress test | 2000 | — | — | — | ⏳ | Document breaking point |
| 8 | 10-year attendance query (1 student) | 50 | — | — | — | ⏳ | Partition pruning, P95 < 200ms |

## Observations

_Space for notes after testing: slow queries, deadlocks, connection limits, queue depth._

## EXPLAIN ANALYZE — Partition Pruning

```sql
-- Paste EXPLAIN output here after test 8
EXPLAIN ANALYZE
SELECT * FROM attendance.records
WHERE academic_year_id = 1
  AND student_id = 12345
ORDER BY attendance_date;
```

**Expected:** Scan on `records_y2025` partition only — not full table.

## Run 1 — 2026-12-17 (session `7dcd85cf`): one school, owner's local machine

**Not the target scenario yet** (45K / 20 schools): one school of the isolated copy, measured through the real stack.

| Item | Value |
|------|-------|
| Machine | Owner's Windows 10 PC, **4 logical CPUs** — PostgreSQL, nginx, PHP and k6 all on it |
| Stack | Herd (nginx + `php-cgi` 8.4, OPcache 256 MB / 32531 files), PostgreSQL 18.2 (factory settings: `shared_buffers` 128MB, `work_mem` 4MB) |
| App | Commit `10a5e60a` + uncommitted fixes; `php artisan optimize` (config/routes/events cached), `APP_DEBUG=false`, file cache + file sessions, persistent DB connections (PP-014) |
| Environment | Separate worktree `D:\Projects\sis-load` (own `.env`) served as Herd site `sis-load.test` on database `sis_e2e_load` — never the live `sis` (PP-019) |
| Data | `sis:e2e-seed` + `sis:qa-scale --students=1480 --teachers=110 --rooms=45 --sections-per-class=13 --section-capacity=38`: 1,480 students (1,431 active enrollments, 11,254 enrollment subjects) in 39 sections of 38, 110 teachers, 45 rooms |
| Tool | k6 `tests/load/authenticated-pages.js`: signed-in managers (100 sessions, users 1–2) making Inertia visits to 8 pages (dashboard, students, teachers, enrollments, attendance, leave, gradebook, timetable), 1–3 s think time |

| Concurrent users | Requests/s | Median | P95 | Failed | Budget (P95 list 1 s / workspace 2 s) |
|---|---|---|---|---|---|
| 10 | 3.7 | 179 ms | 406 ms | 0 % | ✅ |
| 25 | 5.9 | 1.03 s | 2.98 s | 0 % | ❌ |
| 50 | 6.7 | 4.23 s | 7.41 s | 0 % | ❌ |
| 100 | 7.6 | 9.46 s | 11.55 s | 0 % | ❌ |

Bare request (`/up`, 1 user): median 23 ms — framework start-up is small; a page costs ~130–200 ms of its own work
(SQL 25–45 ms, the rest PHP building the props).

**Findings**

1. **Stable under overload:** 0 errors and 0 wrong responses at 100 users — requests queue, nothing breaks.
2. **Throughput ceiling ~7 requests/s** on this machine: CPU-bound (4 threads shared by every component, including the
   load generator). Response time then grows with the queue, not with the data.
3. **Capacity on this hardware:** ~10 simultaneous active users within budget. Staff think between clicks; 10 active
   users ≈ a few dozen signed-in staff. Far below 20 schools.
4. The first run failed 28 % — **test bug, not the app:** sessions of accounts without some pages' permissions got
   correct 403s. `make-sessions.php` gained `LOAD_USERS`.

**What decides the 45K target** (owner's decisions — PROJECT-DECISIONS PP-021..PP-023):
production hardware (cores, a server separate from the database), a multi-worker PHP runtime, and per-page PHP cost.

## Sign-Off

| Role | Name | Date | Approved |
|------|------|------|----------|
| Tech Lead | | | ⏳ |
| DBA | | | ⏳ |

## Next Actions

- [ ] Run tests before production (Phase F)
- [ ] Record results in this file
- [ ] Fix failures before go-live
