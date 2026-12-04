<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * EXAMIS — assessment plans (خطط التقويم), DEC-062..065.
 *
 * A plan describes HOW a subject is assessed in one academic year: a tree of items
 *   group (term / coursework / final — aggregates its children: mean | sum | weighted)
 *   └ exam (a mark type of the school, a delivery mode, a maximum)
 *       └ exercise (practical work, a maximum)
 *           └ part (a titled share of the exercise's mark)
 * and WHERE it applies: one or more scopes (whole school | branch | specialization | class | section, optional subject).
 * When several active plans match a place, the most specific scope wins (DEC-064).
 *
 * Lifecycle: draft (editable) → active (frozen; a change is a new version) → retired (effective_to set).
 * Plans are never deleted. Items and scopes may only change while their plan is a draft — enforced by triggers.
 * Marks are NOT stored here (exams.student_grades stays the only official source, DEC-001); unit 2 links them.
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::statement('
            CREATE TABLE exams.assessment_plans (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL,
                code VARCHAR(30) NOT NULL,
                name VARCHAR(150) NOT NULL,
                status SMALLINT NOT NULL DEFAULT 1,
                version_no INT NOT NULL DEFAULT 1,
                based_on_plan_id BIGINT,
                effective_from DATE,
                effective_to DATE,
                created_by BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT assessment_plans_school_fk
                    FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plans_year_fk
                    FOREIGN KEY (academic_year_id) REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plans_based_on_fk
                    FOREIGN KEY (based_on_plan_id) REFERENCES exams.assessment_plans(id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plans_user_fk
                    FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL,
                CONSTRAINT assessment_plans_status_check CHECK (status IN (1, 2, 3)),
                CONSTRAINT assessment_plans_version_check CHECK (version_no >= 1),
                CONSTRAINT assessment_plans_code_check CHECK (length(btrim(code)) > 0),
                CONSTRAINT assessment_plans_name_check CHECK (length(btrim(name)) > 0),
                CONSTRAINT assessment_plans_dates_check CHECK (effective_to IS NULL OR effective_from IS NULL OR effective_to >= effective_from),
                CONSTRAINT assessment_plans_active_from_check CHECK (status = 1 OR effective_from IS NOT NULL),
                CONSTRAINT assessment_plans_unique UNIQUE (school_id, academic_year_id, code, version_no),
                CONSTRAINT assessment_plans_id_school_unique UNIQUE (id, school_id)
            )
        ');
        DB::statement('CREATE INDEX assessment_plans_school_year_idx ON exams.assessment_plans (school_id, academic_year_id, status)');
        // At most one active version of a plan code per year.
        DB::statement('CREATE UNIQUE INDEX assessment_plans_one_active_version ON exams.assessment_plans (school_id, academic_year_id, code) WHERE status = 2');

        DB::statement('
            CREATE TABLE exams.assessment_plan_scopes (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                plan_id BIGINT NOT NULL,
                school_id BIGINT NOT NULL,
                branch_id BIGINT,
                department_id BIGINT,
                class_id BIGINT,
                section_id BIGINT,
                subject_id BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT assessment_plan_scopes_plan_fk
                    FOREIGN KEY (plan_id, school_id) REFERENCES exams.assessment_plans(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plan_scopes_branch_fk
                    FOREIGN KEY (branch_id) REFERENCES organization.branches(id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plan_scopes_department_fk
                    FOREIGN KEY (department_id) REFERENCES organization.departments(id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plan_scopes_class_fk
                    FOREIGN KEY (class_id) REFERENCES enrollment.classes(id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plan_scopes_section_fk
                    FOREIGN KEY (section_id) REFERENCES enrollment.sections(id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plan_scopes_subject_fk
                    FOREIGN KEY (subject_id) REFERENCES curriculum.subjects(id) ON DELETE RESTRICT
            )
        ');
        DB::statement('
            CREATE UNIQUE INDEX assessment_plan_scopes_unique ON exams.assessment_plan_scopes (
                plan_id, COALESCE(branch_id, 0), COALESCE(department_id, 0), COALESCE(class_id, 0),
                COALESCE(section_id, 0), COALESCE(subject_id, 0)
            )
        ');

        DB::statement('
            CREATE TABLE exams.assessment_plan_items (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                plan_id BIGINT NOT NULL,
                school_id BIGINT NOT NULL,
                parent_id BIGINT,
                kind SMALLINT NOT NULL,
                title VARCHAR(150) NOT NULL,
                term_id BIGINT,
                exam_type_id BIGINT,
                delivery_mode SMALLINT,
                aggregation SMALLINT,
                max_score NUMERIC(6,2),
                weight NUMERIC(5,2),
                sort_order INT NOT NULL DEFAULT 0,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT assessment_plan_items_plan_fk
                    FOREIGN KEY (plan_id, school_id) REFERENCES exams.assessment_plans(id, school_id) ON DELETE RESTRICT,
                -- NO ACTION (checked at statement end) so a draft subtree can be removed in one statement.
                CONSTRAINT assessment_plan_items_parent_fk
                    FOREIGN KEY (parent_id) REFERENCES exams.assessment_plan_items(id),
                CONSTRAINT assessment_plan_items_term_fk
                    FOREIGN KEY (term_id) REFERENCES academic.terms(id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plan_items_type_fk
                    FOREIGN KEY (exam_type_id, school_id) REFERENCES exams.exam_types(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT assessment_plan_items_kind_check CHECK (kind IN (1, 2, 3, 4)),
                CONSTRAINT assessment_plan_items_delivery_check CHECK (delivery_mode IS NULL OR delivery_mode BETWEEN 1 AND 6),
                CONSTRAINT assessment_plan_items_aggregation_check CHECK (aggregation IS NULL OR aggregation IN (1, 2, 3)),
                CONSTRAINT assessment_plan_items_title_check CHECK (length(btrim(title)) > 0),
                CONSTRAINT assessment_plan_items_max_check CHECK (max_score IS NULL OR (max_score > 0 AND max_score <= 1000)),
                CONSTRAINT assessment_plan_items_weight_check CHECK (weight IS NULL OR (weight >= 0 AND weight <= 100)),
                CONSTRAINT assessment_plan_items_group_check CHECK (kind <> 1 OR (aggregation IS NOT NULL AND exam_type_id IS NULL AND delivery_mode IS NULL)),
                CONSTRAINT assessment_plan_items_exam_check CHECK (kind <> 2 OR (delivery_mode IS NOT NULL AND max_score IS NOT NULL AND aggregation IS NULL)),
                CONSTRAINT assessment_plan_items_leaf_check CHECK (kind NOT IN (3, 4) OR (max_score IS NOT NULL AND exam_type_id IS NULL AND aggregation IS NULL AND term_id IS NULL)),
                CONSTRAINT assessment_plan_items_root_check CHECK (parent_id IS NOT NULL OR kind IN (1, 2))
            )
        ');
        DB::statement('CREATE INDEX assessment_plan_items_plan_idx ON exams.assessment_plan_items (plan_id, parent_id, sort_order)');

        // Frozen once the plan leaves draft: items and scopes are fixed, the plan row may only be retired.
        DB::statement('
            CREATE FUNCTION exams.assessment_plan_children_guard() RETURNS trigger AS $$
            DECLARE
                plan_status SMALLINT;
            BEGIN
                SELECT status INTO plan_status FROM exams.assessment_plans
                 WHERE id = COALESCE(NEW.plan_id, OLD.plan_id);
                IF plan_status IS DISTINCT FROM 1 THEN
                    RAISE EXCEPTION \'assessment plan % is not a draft: its items and scopes are frozen\', COALESCE(NEW.plan_id, OLD.plan_id);
                END IF;
                IF TG_OP = \'UPDATE\' AND NEW.plan_id <> OLD.plan_id THEN
                    RAISE EXCEPTION \'an item or scope cannot move to another plan\';
                END IF;
                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql
        ');
        foreach (['assessment_plan_items', 'assessment_plan_scopes'] as $table) {
            DB::statement("
                CREATE TRIGGER {$table}_guard
                BEFORE INSERT OR UPDATE OR DELETE ON exams.{$table}
                FOR EACH ROW EXECUTE FUNCTION exams.assessment_plan_children_guard()
            ");
            DB::statement("ALTER TABLE exams.{$table} ENABLE ALWAYS TRIGGER {$table}_guard");
        }

        DB::statement('
            CREATE FUNCTION exams.assessment_plans_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = \'DELETE\' THEN
                    RAISE EXCEPTION \'exams.assessment_plans rows are never deleted: retire the plan instead\';
                END IF;
                IF OLD.status <> 1 AND (
                    NEW.school_id <> OLD.school_id OR NEW.academic_year_id <> OLD.academic_year_id
                    OR NEW.code <> OLD.code OR NEW.name <> OLD.name OR NEW.version_no <> OLD.version_no
                    OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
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
        DB::statement('
            CREATE TRIGGER assessment_plans_guard
            BEFORE UPDATE OR DELETE ON exams.assessment_plans
            FOR EACH ROW EXECUTE FUNCTION exams.assessment_plans_guard()
        ');
        DB::statement('ALTER TABLE exams.assessment_plans ENABLE ALWAYS TRIGGER assessment_plans_guard');

        foreach (['assessment_plans', 'assessment_plan_scopes', 'assessment_plan_items'] as $table) {
            DB::statement("ALTER TABLE exams.{$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE exams.{$table} FORCE ROW LEVEL SECURITY");
            DB::statement("
                CREATE POLICY {$table}_school_isolation ON exams.{$table}
                USING (
                    NULLIF(current_setting('app.current_school_id', true), '') IS NOT NULL
                    AND school_id = NULLIF(current_setting('app.current_school_id', true), '')::BIGINT
                )
                WITH CHECK (
                    NULLIF(current_setting('app.current_school_id', true), '') IS NOT NULL
                    AND school_id = NULLIF(current_setting('app.current_school_id', true), '')::BIGINT
                )
            ");
        }
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        if (DB::table('exams.assessment_plans')->where('status', '<>', 1)->exists()) {
            throw new RuntimeException('Refusing to drop exams.assessment_plans: active or retired plans exist.');
        }

        DB::statement('DROP TABLE IF EXISTS exams.assessment_plan_items');
        DB::statement('DROP TABLE IF EXISTS exams.assessment_plan_scopes');
        DB::statement('DROP TABLE IF EXISTS exams.assessment_plans');
        DB::statement('DROP FUNCTION IF EXISTS exams.assessment_plan_children_guard()');
        DB::statement('DROP FUNCTION IF EXISTS exams.assessment_plans_guard()');
    }
};
