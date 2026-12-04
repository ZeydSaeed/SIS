# ADR-026 — Manual grade entry without exam records («نظام الدرجات»)

**Status:** ACCEPTED (owner, 2026-12-01 — blanket approval of the grading-system programme; DEC-067)
**Context owner:** EXAMIS / Grading
**Supersedes:** nothing. **Amends:** DEC-061 for the new `/exams` grading system only (the `/results/sheet` path is untouched).

## Context
SIS no longer manages examinations (owner, DEC-066): exams are on paper outside SIS; SIS records, calculates and reports
grades. `exams.student_grades` is the only official grade source (DEC-001 / DEC-025), but `exam_enrollment_id` and
`exam_session_id` are `NOT NULL` with FKs into the exam tables, so every grade needs an exam seat. `/results/sheet`
works around it by creating hidden exams (DEC-061), which the grading-system brief forbids.

## Decision
Extend `exams.student_grades` with a second, mutually exclusive source path — never a parallel table:

1. `exam_enrollment_id`, `exam_session_id` become nullable.
2. New `assessment_plan_id`, `assessment_item_id` (composite FKs with `school_id` into `exams.assessment_plans` /
   `exams.assessment_plan_items`), `is_excused`, `entry_note`.
3. `CHECK student_grades_source_check`: exam path (seat + session, no item) **xor** assessment path (plan + item, no
   seat/session). The old `NOT NULL` guarantee is kept for the exam path by this CHECK.
4. Partial unique current row per `(enrollment_id, subject_id, assessment_item_id, academic_year_id)`.
5. The in-place-update trigger also freezes the new columns; corrections stay VOID + INSERT.
6. Workflow state (draft → submitted → under review → approved → locked) lives per gradebook sheet in the new
   `grading` schema; grade rows only use Entered (2), Finalized (4), Voided (5).

## Consequences
- One official source; no hidden exams; history preserved.
- Existing readers that INNER JOIN the seat (results calculators, results sheet, exam roster) ignore assessment rows.
- `EloquentPrerequisitePassEvidenceAdapter` (Enrollment) reads finalized grades without the seat join — pre-existing
  semantics, documented risk R1; not changed (owner: touch no other programme).
- Rollback refuses while any assessment-path row exists (no silent data loss).
