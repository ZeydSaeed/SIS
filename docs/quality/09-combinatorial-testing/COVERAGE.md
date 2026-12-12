# Phase 10 — combinatorial coverage, measured

Risk-based: the deepest coverage goes to the academic (grades) and security (who may do what, in which school) paths; the rest is covered per page.

| Space | Factors (levels) | Theoretical | Executed | Coverage | Result |
|---|---|---:|---:|---|---|
| Grading engine (DEC-062/069/078/080) | months 4 × decimals 3 × pass mark 4 × decision cap 4 × mid-year mark class 6 × final-exam mark class 6 × adjustments 4 | 27,648 | 4,000 seeded cases | **pairwise 408/408 = 100%**, **three-way 2,876/2,956 = 97.3%** | 0 mismatches vs oracle (`GradingOracleTest`, guard fails below 100% / 90%) |
| Decision allocation | 1–12 subjects × ranks × component failure × incomplete × budget 5 values | — | 4,000 cases | random + invariants | 0 mismatches |
| Stored results (database) | every enrollment × subject of stages A/B/C | 3,700 / 8,215 / 12,417 | all | **100%** | 0 mismatches |
| Authorization — web GET | 5 personas × 143 routes | 715 | 715 | **exhaustive** | no leak, no 5xx |
| Authorization — API GET | 5 personas (incl. forged school header) × 127 | 635 | 635 | **exhaustive** | forged header 127/127 refused |
| Authorization — web writes | 5 × 259 | 1,295 | 1,295 | **exhaustive** (empty payload) | no unauthorised accept, no 5xx |
| Authorization — API writes | 5 × 150 | 750 | 750 | **exhaustive** (empty payload) | same |
| Pages × devices | 109 pages × {desktop, phone} | 218 | 218 | **exhaustive** | 219/219 (findings F-016/F-017) |
| Grade lifecycle transitions | sheet states × actions × actors (owner rules) | — | 28 scripted steps (each refusal and each allowed move) | all refusal codes of `GradebookWorkflow` reached | 28/28 |
| Load | users 1/5/10/25/50/100 × stage C | 6 levels | 6 | — | 0% errors |

**Not covered (recorded, not hidden):**
- Write routes with *valid* payloads across schools for modules other than grading (the empty-payload sweep stops at validation).
- Filters × sort × search × pagination per list page (only the default view is swept; the e2e suite covers some search/filter paths).
- Three-way interactions outside grading.
