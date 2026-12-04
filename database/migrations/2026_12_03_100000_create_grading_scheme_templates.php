<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «نظام الدرجات» (owner's request, 2026-12-03):
 * 1. grading.scheme_templates — the school's own starting templates of a grading scheme (the «البداية» choices): a
 *    tree saved from a scheme, reusable in any year (terms by order, not by id). Archived, never deleted.
 * 2. A DRAFT scheme that was never used may now be deleted (it holds no grade and no result); an active or
 *    inactive one still may not — retire it instead. Grades, sheets and results reference schemes with RESTRICT, so
 *    a used scheme can never lose its rows.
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

        DB::statement("
            CREATE TABLE grading.scheme_templates (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                name VARCHAR(150) NOT NULL,
                description VARCHAR(500),
                tree JSONB NOT NULL,
                settings JSONB NOT NULL DEFAULT '{}'::jsonb,
                status SMALLINT NOT NULL DEFAULT 1,
                version INT NOT NULL DEFAULT 1,
                source_plan_id BIGINT,
                created_by BIGINT,
                updated_by BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT scheme_templates_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT scheme_templates_name_check CHECK (length(btrim(name)) > 0),
                CONSTRAINT scheme_templates_tree_check CHECK (jsonb_typeof(tree) = 'array'),
                CONSTRAINT scheme_templates_status_check CHECK (status IN (1, 2))
            )
        ");
        DB::statement('CREATE UNIQUE INDEX scheme_templates_active_name ON grading.scheme_templates (school_id, lower(name)) WHERE status = 1');
        DB::statement('CREATE TRIGGER scheme_templates_no_delete BEFORE DELETE ON grading.scheme_templates FOR EACH ROW EXECUTE FUNCTION grading.reject_delete()');
        DB::statement('ALTER TABLE grading.scheme_templates ENABLE ALWAYS TRIGGER scheme_templates_no_delete');
        DB::statement('ALTER TABLE grading.scheme_templates ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE grading.scheme_templates FORCE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY scheme_templates_school_isolation ON grading.scheme_templates USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');

        $this->planGuard(allowDraftDelete: true);
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        if (DB::table('grading.scheme_templates')->exists()) {
            throw new RuntimeException('Refusing to drop grading.scheme_templates: templates exist.');
        }
        DB::statement('DROP TABLE grading.scheme_templates');
        $this->planGuard(allowDraftDelete: false);
    }

    private function planGuard(bool $allowDraftDelete): void
    {
        $delete = $allowDraftDelete
            ? "IF TG_OP = 'DELETE' THEN
                    IF OLD.status <> 1 THEN
                        RAISE EXCEPTION 'exams.assessment_plans %: only a draft is deleted — retire an active scheme instead', OLD.id;
                    END IF;
                    RETURN OLD;
                END IF;"
            : "IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'exams.assessment_plans rows are never deleted: retire the plan instead';
                END IF;";
        DB::unprepared("
            CREATE OR REPLACE FUNCTION exams.assessment_plans_guard() RETURNS trigger AS \$\$
            BEGIN
                {$delete}
                IF OLD.status <> 1 AND (
                    NEW.school_id <> OLD.school_id OR NEW.academic_year_id <> OLD.academic_year_id
                    OR NEW.code <> OLD.code OR NEW.name <> OLD.name OR NEW.version_no <> OLD.version_no
                    OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
                    OR NEW.pass_score IS DISTINCT FROM OLD.pass_score OR NEW.decimals <> OLD.decimals
                    OR NEW.max_failed_subjects IS DISTINCT FROM OLD.max_failed_subjects
                    OR NEW.decision_cap IS DISTINCT FROM OLD.decision_cap
                ) THEN
                    RAISE EXCEPTION 'assessment plan % is frozen: create a new version instead', OLD.id;
                END IF;
                IF OLD.status = 3 AND NEW.status <> 3 THEN
                    RAISE EXCEPTION 'a retired assessment plan cannot come back';
                END IF;
                IF OLD.status = 2 AND NEW.status = 1 THEN
                    RAISE EXCEPTION 'an active assessment plan cannot return to draft';
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql
        ");
    }
};
