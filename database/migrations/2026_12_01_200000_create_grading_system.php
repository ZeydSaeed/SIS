<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «نظام الدرجات» (/exams) — ADR-026, DEC-067. Additive.
 *
 * 1. Assessment plans gain grading settings (pass score, decimals, HOLD fields) and item metadata (English title,
 *    independent pass score, required flag, component type).
 * 2. exams.student_grades (the only official grade source) gains a second, mutually exclusive source path: an
 *    assessment-plan item instead of an exam seat. No hidden exams, no parallel table. The in-place-update trigger also
 *    freezes the new columns.
 * 3. Schema `grading`: gradebook sheets + their event log (workflow), adjustments (decision marks), exemptions,
 *    calculation runs and calculated subject results. Every table: school_id + FORCE RLS; nothing is ever deleted.
 *
 * Rollback refuses while any assessment-path grade or grading row exists (no silent data loss).
 */
return new class extends Migration
{
    private const SCHOOL_POLICY = "
        NULLIF(current_setting('app.current_school_id', true), '') IS NOT NULL
        AND school_id = NULLIF(current_setting('app.current_school_id', true), '')::BIGINT
    ";

    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        $this->extendPlans();
        $this->extendStudentGrades();
        $this->createGradingSchema();
    }

    private function extendPlans(): void
    {
        DB::statement('
            ALTER TABLE exams.assessment_plans
                ADD COLUMN pass_score NUMERIC(6,2),
                ADD COLUMN decimals SMALLINT NOT NULL DEFAULT 2,
                ADD COLUMN max_failed_subjects SMALLINT,
                ADD COLUMN decision_cap NUMERIC(6,2),
                ADD CONSTRAINT assessment_plans_pass_check CHECK (pass_score IS NULL OR (pass_score > 0 AND pass_score <= 1000)),
                ADD CONSTRAINT assessment_plans_decimals_check CHECK (decimals BETWEEN 0 AND 4),
                ADD CONSTRAINT assessment_plans_failed_check CHECK (max_failed_subjects IS NULL OR max_failed_subjects >= 0),
                ADD CONSTRAINT assessment_plans_cap_check CHECK (decision_cap IS NULL OR (decision_cap >= 0 AND decision_cap <= 100))
        ');
        DB::statement('
            ALTER TABLE exams.assessment_plan_items
                ADD COLUMN title_en VARCHAR(150),
                ADD COLUMN pass_score NUMERIC(6,2),
                ADD COLUMN is_required BOOLEAN NOT NULL DEFAULT true,
                ADD COLUMN component_type SMALLINT,
                ADD CONSTRAINT assessment_plan_items_pass_check CHECK (pass_score IS NULL OR (pass_score > 0 AND (max_score IS NULL OR pass_score <= max_score))),
                ADD CONSTRAINT assessment_plan_items_component_check CHECK (component_type IS NULL OR component_type BETWEEN 1 AND 13 OR component_type = 99),
                ADD CONSTRAINT assessment_plan_items_id_school_unique UNIQUE (id, school_id)
        ');
        // The plan guard compares the frozen columns of an active plan; the new settings are frozen with it.
        DB::statement('
            CREATE OR REPLACE FUNCTION exams.assessment_plans_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = \'DELETE\' THEN
                    RAISE EXCEPTION \'exams.assessment_plans rows are never deleted: retire the plan instead\';
                END IF;
                IF OLD.status <> 1 AND (
                    NEW.school_id <> OLD.school_id OR NEW.academic_year_id <> OLD.academic_year_id
                    OR NEW.code <> OLD.code OR NEW.name <> OLD.name OR NEW.version_no <> OLD.version_no
                    OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
                    OR NEW.pass_score IS DISTINCT FROM OLD.pass_score OR NEW.decimals <> OLD.decimals
                    OR NEW.max_failed_subjects IS DISTINCT FROM OLD.max_failed_subjects
                    OR NEW.decision_cap IS DISTINCT FROM OLD.decision_cap
                ) THEN
                    RAISE EXCEPTION \'assessment plan % is frozen: create a new version instead\', OLD.id;
                END IF;
                IF OLD.status = 3 AND NEW.status <> 3 THEN
                    RAISE EXCEPTION \'a retired assessment plan cannot come back\';
                END IF;
                IF OLD.status = 2 AND NEW.status = 1 THEN
                    RAISE EXCEPTION \'an active assessment plan cannot return to draft\';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        ');
    }

    private function extendStudentGrades(): void
    {
        DB::statement('ALTER TABLE exams.student_grades ALTER COLUMN exam_enrollment_id DROP NOT NULL');
        DB::statement('ALTER TABLE exams.student_grades ALTER COLUMN exam_session_id DROP NOT NULL');
        DB::statement('
            ALTER TABLE exams.student_grades
                ADD COLUMN assessment_plan_id BIGINT,
                ADD COLUMN assessment_item_id BIGINT,
                ADD COLUMN is_excused BOOLEAN NOT NULL DEFAULT false,
                ADD COLUMN entry_note VARCHAR(500)
        ');
        DB::statement('
            ALTER TABLE exams.student_grades
                ADD CONSTRAINT student_grades_source_check CHECK (
                    (exam_enrollment_id IS NOT NULL AND exam_session_id IS NOT NULL
                        AND assessment_plan_id IS NULL AND assessment_item_id IS NULL)
                    OR (exam_enrollment_id IS NULL AND exam_session_id IS NULL
                        AND assessment_plan_id IS NOT NULL AND assessment_item_id IS NOT NULL)
                ),
                ADD CONSTRAINT student_grades_excused_check CHECK (NOT is_excused OR is_absent),
                ADD CONSTRAINT student_grades_assessment_plan_fk
                    FOREIGN KEY (assessment_plan_id, school_id)
                    REFERENCES exams.assessment_plans(id, school_id) ON DELETE RESTRICT,
                ADD CONSTRAINT student_grades_assessment_item_fk
                    FOREIGN KEY (assessment_item_id, school_id)
                    REFERENCES exams.assessment_plan_items(id, school_id) ON DELETE RESTRICT
        ');
        DB::statement('
            CREATE UNIQUE INDEX student_grades_current_assessment_uidx
            ON exams.student_grades (enrollment_id, subject_id, assessment_item_id, academic_year_id)
            WHERE is_current AND assessment_item_id IS NOT NULL
        ');
        DB::statement('
            CREATE INDEX student_grades_assessment_item_idx
            ON exams.student_grades (school_id, academic_year_id, assessment_item_id, subject_id)
            WHERE assessment_item_id IS NOT NULL
        ');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION exams.reject_student_grades_in_place_update()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF ROW(NEW.id, NEW.academic_year_id, NEW.school_id, NEW.exam_enrollment_id, NEW.exam_session_id,
                       NEW.enrollment_id, NEW.student_id, NEW.subject_id, NEW.score, NEW.max_score, NEW.is_absent,
                       NEW.correction_of_grade_id, NEW.entered_by, NEW.entered_at, NEW.created_at,
                       NEW.assessment_plan_id, NEW.assessment_item_id, NEW.is_excused, NEW.entry_note)
                   IS DISTINCT FROM
                   ROW(OLD.id, OLD.academic_year_id, OLD.school_id, OLD.exam_enrollment_id, OLD.exam_session_id,
                       OLD.enrollment_id, OLD.student_id, OLD.subject_id, OLD.score, OLD.max_score, OLD.is_absent,
                       OLD.correction_of_grade_id, OLD.entered_by, OLD.entered_at, OLD.created_at,
                       OLD.assessment_plan_id, OLD.assessment_item_id, OLD.is_excused, OLD.entry_note)
                THEN
                    RAISE EXCEPTION 'exams.student_grades %: an official grade is immutable in place — correct it through VOID + INSERT', OLD.id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status = 5 THEN
                    RAISE EXCEPTION 'exams.student_grades %: a voided grade is terminal', OLD.id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status = OLD.status THEN
                    IF NEW.is_current IS DISTINCT FROM OLD.is_current OR NEW.finalized_at IS DISTINCT FROM OLD.finalized_at THEN
                        RAISE EXCEPTION 'exams.student_grades %: without a status transition only updated_at may change', OLD.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF NEW.status = 4 THEN
                    IF OLD.status NOT IN (1, 2, 3) OR NOT OLD.is_current OR NOT NEW.is_current
                       OR OLD.finalized_at IS NOT NULL OR NEW.finalized_at IS NULL THEN
                        RAISE EXCEPTION 'exams.student_grades %: only a current draft / entered / submitted grade can be finalized, setting finalized_at once', OLD.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF NEW.status = 5 THEN
                    IF NOT OLD.is_current OR NEW.is_current OR NEW.finalized_at IS DISTINCT FROM OLD.finalized_at THEN
                        RAISE EXCEPTION 'exams.student_grades %: only a current grade can be voided, and it stops being current', OLD.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSE
                    RAISE EXCEPTION 'exams.student_grades %: status % -> % is not an allowed transition', OLD.id, OLD.status, NEW.status
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
            SQL);
    }

    private function createGradingSchema(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS grading');

        DB::statement('
            CREATE TABLE grading.gradebook_sheets (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL,
                plan_id BIGINT NOT NULL,
                item_id BIGINT NOT NULL,
                subject_id BIGINT NOT NULL,
                section_id BIGINT NOT NULL,
                status SMALLINT NOT NULL DEFAULT 1,
                lock_version INT NOT NULL DEFAULT 0,
                submitted_by BIGINT,
                submitted_at TIMESTAMPTZ,
                reviewed_by BIGINT,
                reviewed_at TIMESTAMPTZ,
                approved_by BIGINT,
                approved_at TIMESTAMPTZ,
                locked_by BIGINT,
                locked_at TIMESTAMPTZ,
                last_note VARCHAR(500),
                created_by BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT gradebook_sheets_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT gradebook_sheets_year_fk FOREIGN KEY (academic_year_id) REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                CONSTRAINT gradebook_sheets_plan_fk FOREIGN KEY (plan_id, school_id) REFERENCES exams.assessment_plans(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT gradebook_sheets_item_fk FOREIGN KEY (item_id, school_id) REFERENCES exams.assessment_plan_items(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT gradebook_sheets_subject_fk FOREIGN KEY (subject_id) REFERENCES curriculum.subjects(id) ON DELETE RESTRICT,
                CONSTRAINT gradebook_sheets_section_fk FOREIGN KEY (section_id) REFERENCES enrollment.sections(id) ON DELETE RESTRICT,
                CONSTRAINT gradebook_sheets_status_check CHECK (status BETWEEN 1 AND 5),
                CONSTRAINT gradebook_sheets_submitted_check CHECK (status = 1 OR submitted_at IS NOT NULL),
                CONSTRAINT gradebook_sheets_approved_check CHECK (status < 4 OR (approved_at IS NOT NULL AND approved_by IS NOT NULL)),
                CONSTRAINT gradebook_sheets_four_eyes_check CHECK (approved_by IS NULL OR submitted_by IS NULL OR approved_by <> submitted_by),
                CONSTRAINT gradebook_sheets_unique UNIQUE (school_id, academic_year_id, item_id, subject_id, section_id),
                CONSTRAINT gradebook_sheets_id_school_unique UNIQUE (id, school_id)
            )
        ');
        DB::statement('CREATE INDEX gradebook_sheets_year_status_idx ON grading.gradebook_sheets (school_id, academic_year_id, status)');
        DB::statement('CREATE INDEX gradebook_sheets_section_idx ON grading.gradebook_sheets (school_id, academic_year_id, section_id, subject_id)');

        DB::statement('
            CREATE TABLE grading.gradebook_sheet_events (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                sheet_id BIGINT NOT NULL,
                school_id BIGINT NOT NULL,
                action SMALLINT NOT NULL,
                from_status SMALLINT,
                to_status SMALLINT NOT NULL,
                note VARCHAR(500),
                affected INT NOT NULL DEFAULT 0,
                actor_id BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT gradebook_sheet_events_sheet_fk FOREIGN KEY (sheet_id, school_id) REFERENCES grading.gradebook_sheets(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT gradebook_sheet_events_actor_fk FOREIGN KEY (actor_id) REFERENCES public.users(id) ON DELETE SET NULL,
                CONSTRAINT gradebook_sheet_events_action_check CHECK (action BETWEEN 1 AND 9),
                CONSTRAINT gradebook_sheet_events_status_check CHECK (to_status BETWEEN 1 AND 5)
            )
        ');
        DB::statement('CREATE INDEX gradebook_sheet_events_sheet_idx ON grading.gradebook_sheet_events (sheet_id, id)');

        DB::statement('
            CREATE TABLE grading.adjustments (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL,
                enrollment_id BIGINT NOT NULL,
                student_id BIGINT NOT NULL,
                subject_id BIGINT NOT NULL,
                adjustment_type SMALLINT NOT NULL,
                amount NUMERIC(6,2) NOT NULL,
                reason VARCHAR(500) NOT NULL,
                reference VARCHAR(200),
                authority VARCHAR(200),
                status SMALLINT NOT NULL DEFAULT 1,
                requested_by BIGINT,
                requested_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                decided_by BIGINT,
                decided_at TIMESTAMPTZ,
                decision_note VARCHAR(500),
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT adjustments_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT adjustments_year_fk FOREIGN KEY (academic_year_id) REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                CONSTRAINT adjustments_enrollment_fk FOREIGN KEY (enrollment_id, school_id) REFERENCES enrollment.enrollments(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT adjustments_student_fk FOREIGN KEY (student_id) REFERENCES students.students(id) ON DELETE RESTRICT,
                CONSTRAINT adjustments_subject_fk FOREIGN KEY (subject_id) REFERENCES curriculum.subjects(id) ON DELETE RESTRICT,
                CONSTRAINT adjustments_type_check CHECK (adjustment_type IN (1, 2, 3, 9)),
                CONSTRAINT adjustments_amount_check CHECK (amount <> 0 AND amount BETWEEN -100 AND 100),
                CONSTRAINT adjustments_reason_check CHECK (length(btrim(reason)) > 0),
                CONSTRAINT adjustments_status_check CHECK (status BETWEEN 1 AND 4),
                CONSTRAINT adjustments_decided_check CHECK (status = 1 OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
                CONSTRAINT adjustments_four_eyes_check CHECK (decided_by IS NULL OR requested_by IS NULL OR decided_by <> requested_by)
            )
        ');
        DB::statement('CREATE INDEX adjustments_lookup_idx ON grading.adjustments (school_id, academic_year_id, subject_id, enrollment_id, status)');

        DB::statement('
            CREATE TABLE grading.exemptions (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL,
                enrollment_id BIGINT,
                department_id BIGINT,
                class_id BIGINT,
                section_id BIGINT,
                subject_id BIGINT NOT NULL,
                method SMALLINT NOT NULL,
                score NUMERIC(6,2),
                reason VARCHAR(500) NOT NULL,
                reference VARCHAR(200),
                status SMALLINT NOT NULL DEFAULT 1,
                requested_by BIGINT,
                requested_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                decided_by BIGINT,
                decided_at TIMESTAMPTZ,
                decision_note VARCHAR(500),
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT exemptions_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT exemptions_year_fk FOREIGN KEY (academic_year_id) REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                CONSTRAINT exemptions_enrollment_fk FOREIGN KEY (enrollment_id, school_id) REFERENCES enrollment.enrollments(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT exemptions_department_fk FOREIGN KEY (department_id) REFERENCES organization.departments(id) ON DELETE RESTRICT,
                CONSTRAINT exemptions_class_fk FOREIGN KEY (class_id) REFERENCES enrollment.classes(id) ON DELETE RESTRICT,
                CONSTRAINT exemptions_section_fk FOREIGN KEY (section_id) REFERENCES enrollment.sections(id) ON DELETE RESTRICT,
                CONSTRAINT exemptions_subject_fk FOREIGN KEY (subject_id) REFERENCES curriculum.subjects(id) ON DELETE RESTRICT,
                CONSTRAINT exemptions_method_check CHECK (method IN (1, 2)),
                CONSTRAINT exemptions_score_check CHECK ((method = 1 AND score IS NULL) OR (method = 2 AND score IS NOT NULL AND score >= 0 AND score <= 1000)),
                CONSTRAINT exemptions_reason_check CHECK (length(btrim(reason)) > 0),
                CONSTRAINT exemptions_status_check CHECK (status BETWEEN 1 AND 4),
                CONSTRAINT exemptions_decided_check CHECK (status = 1 OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
                CONSTRAINT exemptions_four_eyes_check CHECK (decided_by IS NULL OR requested_by IS NULL OR decided_by <> requested_by),
                CONSTRAINT exemptions_section_class_check CHECK (section_id IS NULL OR class_id IS NOT NULL)
            )
        ');
        DB::statement('CREATE INDEX exemptions_lookup_idx ON grading.exemptions (school_id, academic_year_id, subject_id, status)');

        DB::statement('
            CREATE TABLE grading.calculation_runs (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL,
                plan_id BIGINT NOT NULL,
                subject_id BIGINT NOT NULL,
                section_id BIGINT NOT NULL,
                students INT NOT NULL DEFAULT 0,
                complete INT NOT NULL DEFAULT 0,
                incomplete INT NOT NULL DEFAULT 0,
                passed INT NOT NULL DEFAULT 0,
                failed INT NOT NULL DEFAULT 0,
                initiated_by BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT calculation_runs_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT calculation_runs_plan_fk FOREIGN KEY (plan_id, school_id) REFERENCES exams.assessment_plans(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT calculation_runs_subject_fk FOREIGN KEY (subject_id) REFERENCES curriculum.subjects(id) ON DELETE RESTRICT,
                CONSTRAINT calculation_runs_section_fk FOREIGN KEY (section_id) REFERENCES enrollment.sections(id) ON DELETE RESTRICT,
                CONSTRAINT calculation_runs_id_school_unique UNIQUE (id, school_id)
            )
        ');
        DB::statement('CREATE INDEX calculation_runs_scope_idx ON grading.calculation_runs (school_id, academic_year_id, subject_id, section_id, id)');

        DB::statement('
            CREATE TABLE grading.subject_results (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL,
                run_id BIGINT NOT NULL,
                plan_id BIGINT NOT NULL,
                enrollment_id BIGINT NOT NULL,
                student_id BIGINT NOT NULL,
                subject_id BIGINT NOT NULL,
                section_id BIGINT NOT NULL,
                raw_score NUMERIC(7,2),
                adjustment_total NUMERIC(7,2) NOT NULL DEFAULT 0,
                final_score NUMERIC(7,2),
                max_score NUMERIC(7,2) NOT NULL,
                pass_score NUMERIC(7,2) NOT NULL,
                status SMALLINT NOT NULL,
                is_current BOOLEAN NOT NULL DEFAULT true,
                input_fingerprint CHAR(64) NOT NULL,
                trace JSONB NOT NULL,
                calculated_by BIGINT,
                calculated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT subject_results_run_fk FOREIGN KEY (run_id, school_id) REFERENCES grading.calculation_runs(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT subject_results_plan_fk FOREIGN KEY (plan_id, school_id) REFERENCES exams.assessment_plans(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT subject_results_enrollment_fk FOREIGN KEY (enrollment_id, school_id) REFERENCES enrollment.enrollments(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT subject_results_student_fk FOREIGN KEY (student_id) REFERENCES students.students(id) ON DELETE RESTRICT,
                CONSTRAINT subject_results_subject_fk FOREIGN KEY (subject_id) REFERENCES curriculum.subjects(id) ON DELETE RESTRICT,
                CONSTRAINT subject_results_status_check CHECK (status BETWEEN 1 AND 5),
                CONSTRAINT subject_results_max_check CHECK (max_score > 0)
            )
        ');
        DB::statement('
            CREATE UNIQUE INDEX subject_results_current_uidx
            ON grading.subject_results (school_id, academic_year_id, enrollment_id, subject_id) WHERE is_current
        ');
        DB::statement('CREATE INDEX subject_results_section_idx ON grading.subject_results (school_id, academic_year_id, section_id, subject_id) WHERE is_current');
        DB::statement('CREATE INDEX subject_results_student_idx ON grading.subject_results (student_id, academic_year_id) WHERE is_current');

        // Nothing in `grading` is ever deleted; events are append-only; results only stop being current.
        DB::statement('
            CREATE FUNCTION grading.reject_delete() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION \'grading.% rows are never deleted\', TG_TABLE_NAME;
            END;
            $$ LANGUAGE plpgsql
        ');
        DB::statement('
            CREATE FUNCTION grading.reject_update() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION \'grading.% rows are append-only\', TG_TABLE_NAME;
            END;
            $$ LANGUAGE plpgsql
        ');
        DB::statement('
            CREATE FUNCTION grading.subject_results_guard() RETURNS trigger AS $$
            BEGIN
                IF NOT (OLD.is_current AND NOT NEW.is_current)
                   OR (to_jsonb(NEW) - \'is_current\') IS DISTINCT FROM (to_jsonb(OLD) - \'is_current\') THEN
                    RAISE EXCEPTION \'grading.subject_results %: a result only stops being current\', OLD.id;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        ');
        DB::statement('
            CREATE FUNCTION grading.decision_guard() RETURNS trigger AS $$
            BEGIN
                IF (to_jsonb(NEW) - ARRAY[\'status\', \'decided_by\', \'decided_at\', \'decision_note\', \'updated_at\'])
                   IS DISTINCT FROM (to_jsonb(OLD) - ARRAY[\'status\', \'decided_by\', \'decided_at\', \'decision_note\', \'updated_at\']) THEN
                    RAISE EXCEPTION \'grading.% %: only the decision may change\', TG_TABLE_NAME, OLD.id;
                END IF;
                IF NOT ((OLD.status = 1 AND NEW.status IN (2, 3, 4)) OR (OLD.status = 2 AND NEW.status = 4)) THEN
                    RAISE EXCEPTION \'grading.% %: status % -> % is not allowed\', TG_TABLE_NAME, OLD.id, OLD.status, NEW.status;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        ');

        foreach (['gradebook_sheets', 'gradebook_sheet_events', 'adjustments', 'exemptions', 'calculation_runs', 'subject_results'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON grading.{$table} FOR EACH ROW EXECUTE FUNCTION grading.reject_delete()");
            DB::statement("ALTER TABLE grading.{$table} ENABLE ALWAYS TRIGGER {$table}_no_delete");
        }
        foreach (['gradebook_sheet_events', 'calculation_runs'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_no_update BEFORE UPDATE ON grading.{$table} FOR EACH ROW EXECUTE FUNCTION grading.reject_update()");
            DB::statement("ALTER TABLE grading.{$table} ENABLE ALWAYS TRIGGER {$table}_no_update");
        }
        DB::statement('CREATE TRIGGER subject_results_guard BEFORE UPDATE ON grading.subject_results FOR EACH ROW EXECUTE FUNCTION grading.subject_results_guard()');
        DB::statement('ALTER TABLE grading.subject_results ENABLE ALWAYS TRIGGER subject_results_guard');
        foreach (['adjustments', 'exemptions'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_decision_guard BEFORE UPDATE ON grading.{$table} FOR EACH ROW EXECUTE FUNCTION grading.decision_guard()");
            DB::statement("ALTER TABLE grading.{$table} ENABLE ALWAYS TRIGGER {$table}_decision_guard");
        }

        foreach (['gradebook_sheets', 'gradebook_sheet_events', 'adjustments', 'exemptions', 'calculation_runs', 'subject_results'] as $table) {
            DB::statement("ALTER TABLE grading.{$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE grading.{$table} FORCE ROW LEVEL SECURITY");
            DB::statement('CREATE POLICY '.$table.'_school_isolation ON grading.'.$table.' USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');
        }
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        if (DB::table('exams.student_grades')->whereNotNull('assessment_item_id')->exists()
            || DB::table('grading.gradebook_sheets')->exists()) {
            throw new RuntimeException('Refusing to roll back the grading system: assessment-path grades or gradebook sheets exist.');
        }

        DB::statement('DROP SCHEMA grading CASCADE');
        DB::statement('DROP INDEX IF EXISTS exams.student_grades_current_assessment_uidx');
        DB::statement('DROP INDEX IF EXISTS exams.student_grades_assessment_item_idx');
        DB::statement('
            ALTER TABLE exams.student_grades
                DROP CONSTRAINT IF EXISTS student_grades_source_check,
                DROP CONSTRAINT IF EXISTS student_grades_excused_check,
                DROP CONSTRAINT IF EXISTS student_grades_assessment_plan_fk,
                DROP CONSTRAINT IF EXISTS student_grades_assessment_item_fk,
                DROP COLUMN IF EXISTS assessment_plan_id,
                DROP COLUMN IF EXISTS assessment_item_id,
                DROP COLUMN IF EXISTS is_excused,
                DROP COLUMN IF EXISTS entry_note
        ');
        DB::statement('ALTER TABLE exams.student_grades ALTER COLUMN exam_enrollment_id SET NOT NULL');
        DB::statement('ALTER TABLE exams.student_grades ALTER COLUMN exam_session_id SET NOT NULL');
        DB::statement('
            ALTER TABLE exams.assessment_plan_items
                DROP CONSTRAINT IF EXISTS assessment_plan_items_id_school_unique,
                DROP COLUMN IF EXISTS title_en, DROP COLUMN IF EXISTS pass_score,
                DROP COLUMN IF EXISTS is_required, DROP COLUMN IF EXISTS component_type
        ');
        DB::statement('
            ALTER TABLE exams.assessment_plans
                DROP COLUMN IF EXISTS pass_score, DROP COLUMN IF EXISTS decimals,
                DROP COLUMN IF EXISTS max_failed_subjects, DROP COLUMN IF EXISTS decision_cap
        ');
        $this->restoreOriginalGradeGuard();
    }

    /** The in-place-update guard as migration 2026_10_22_120000 created it (before the assessment columns). */
    private function restoreOriginalGradeGuard(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION exams.reject_student_grades_in_place_update()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF ROW(NEW.id, NEW.academic_year_id, NEW.school_id, NEW.exam_enrollment_id, NEW.exam_session_id,
                       NEW.enrollment_id, NEW.student_id, NEW.subject_id, NEW.score, NEW.max_score, NEW.is_absent,
                       NEW.correction_of_grade_id, NEW.entered_by, NEW.entered_at, NEW.created_at)
                   IS DISTINCT FROM
                   ROW(OLD.id, OLD.academic_year_id, OLD.school_id, OLD.exam_enrollment_id, OLD.exam_session_id,
                       OLD.enrollment_id, OLD.student_id, OLD.subject_id, OLD.score, OLD.max_score, OLD.is_absent,
                       OLD.correction_of_grade_id, OLD.entered_by, OLD.entered_at, OLD.created_at)
                THEN
                    RAISE EXCEPTION 'exams.student_grades %: an official grade is immutable in place — correct it through VOID + INSERT', OLD.id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status = 5 THEN
                    RAISE EXCEPTION 'exams.student_grades %: a voided grade is terminal', OLD.id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status = OLD.status THEN
                    IF NEW.is_current IS DISTINCT FROM OLD.is_current OR NEW.finalized_at IS DISTINCT FROM OLD.finalized_at THEN
                        RAISE EXCEPTION 'exams.student_grades %: without a status transition only updated_at may change', OLD.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF NEW.status = 4 THEN
                    IF OLD.status NOT IN (1, 2, 3) OR NOT OLD.is_current OR NOT NEW.is_current
                       OR OLD.finalized_at IS NOT NULL OR NEW.finalized_at IS NULL THEN
                        RAISE EXCEPTION 'exams.student_grades %: only a current draft / entered / submitted grade can be finalized, setting finalized_at once', OLD.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF NEW.status = 5 THEN
                    IF NOT OLD.is_current OR NEW.is_current OR NEW.finalized_at IS DISTINCT FROM OLD.finalized_at THEN
                        RAISE EXCEPTION 'exams.student_grades %: only a current grade can be voided, and it stops being current', OLD.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSE
                    RAISE EXCEPTION 'exams.student_grades %: status % -> % is not an allowed transition', OLD.id, OLD.status, NEW.status
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
            SQL);
    }
};
