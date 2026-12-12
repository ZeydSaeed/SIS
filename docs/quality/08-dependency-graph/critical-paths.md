# Critical paths — what a change reaches, and what guards it

Derived from the measured graph (`dependency-graph.md`, `dependency-matrix.md`; regenerate with `scripts/quality/dependency_graph.py` + `fk-graph.sql`). Layer direction itself is enforced by `php artisan architecture:validate --fitness` (11 gates, PASS).

## Highest-reach contexts (a change here needs the widest regression)
| Context | Imported by (fan-in) | Why it matters | Guards |
|---|---:|---|---|
| Enrollment | 11 contexts | the student's place (class, section, department, year) — every academic module reads it | pg suite (Enrollment*, SafeDelete), e2e `enrollment`, `sis:audit-data-quality` (~40 checks) |
| Teachers | 8 | assignments drive timetable, attendance, grading entry rights | pg Teachers*, e2e `teachers` (14/14) |
| Attendance | 6 | read by grading (absence), leave, reports | pg Attendance* + `AttendanceScenarioMatrixPostgreSqlTest`, e2e `attendance` |
| Academic | 5 | the year / terms every operation is scoped to | pg Academic*, year-scoping in every handler |
| Exams → Grading → Results → Portal | chain | the official mark (DEC-001) becomes a result, a decision, a publication, a student's view | `GradingOracleTest` (pairwise 100%), `GradingReconciliationTest` (12,417/12,417 at C), `GradingLifecycleTest` (28/28), integrity triggers 7/7, publication/drift pg tests (44/44) |

## Database chains (foreign keys across schemas)
`timetable` → `organization` (24 keys), `graduation` → `organization` (14), `timetable`/`leave`/`attendance` → `public` (users, 13/12/12). A school-structure change (branches, departments, rooms) reaches timetable and graduation first; safe delete (`PostgresSafeDeleter`) refuses while any of these keys still point at the row.

## This session's changes and their impact radius
See `impact-analysis.md`. Each change was re-tested across its radius:
| Change | Radius | Re-tested |
|---|---|---|
| QA-D-003 `EloquentResultPublicationRepository` (Results) | Grading, Portal | publication + drift pg suites 44/44; lifecycle 28/28; full pg suite |
| QA-D-005 `GradingReadPort`/`GradingQueries`/`EloquentGradingReadRepository` (Grading) | Committee, Results | output fingerprint identical (both modes); Grading/Results pg 53/54 (1 = G1); page sweep 219/219; full pg suite |
| QA-D-004 `sis-ribbon-layout.ts` (front end) | 8 importers (students, enrollments, attendance, admission drafts, holidays, rooms, sidebar header, fit hook) | e2e students/enrollment/attendance/curriculum/teachers 37/37 on a fresh copy; page sweep (all 109 pages, no JS error) on the new build |
| QA-D-001 `config/inertia.php` | whole app (DevTools routes) | regression test; full pg suite; architecture gate |
