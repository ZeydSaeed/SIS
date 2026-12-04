<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «مخططات الدرجات» (owner's request, 2026-12-04):
 * 1. «دالة» — a calculated item may apply a function from the library to its children (aggregation 4):
 *    `function_code` (PlanFunction) and its number `function_arg` (n, or a pass percentage). A function is stored
 *    exactly when the aggregation is 4.
 * 2. The school's own «نوع المكوّن» and «نوع التقويم» (grading.item_types, codes >= 100): an item's component_type
 *    may be one of them; an assessment period's evaluation_type names its evaluation type (the delivery mode stays).
 *    Types are archived, never deleted.
 * Additive only: no existing row changes.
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

        DB::statement('
            ALTER TABLE exams.assessment_plan_items
                ADD COLUMN function_code VARCHAR(30),
                ADD COLUMN function_arg NUMERIC(8,2),
                ADD COLUMN evaluation_type SMALLINT
        ');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_aggregation_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_aggregation_check CHECK (aggregation IS NULL OR aggregation IN (1, 2, 3, 4))');
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_function_check CHECK ((aggregation IS NOT DISTINCT FROM 4) = (function_code IS NOT NULL) AND (function_arg IS NULL OR function_code IS NOT NULL))');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_component_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_component_check CHECK (component_type IS NULL OR component_type BETWEEN 1 AND 13 OR component_type = 99 OR component_type >= 100)');
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_evaluation_check CHECK (evaluation_type IS NULL OR (evaluation_type >= 100 AND kind = 2))');

        DB::statement('
            CREATE TABLE grading.item_types (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                category SMALLINT NOT NULL,
                code SMALLINT NOT NULL,
                name VARCHAR(100) NOT NULL,
                status SMALLINT NOT NULL DEFAULT 1,
                created_by BIGINT,
                updated_by BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT item_types_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT item_types_category_check CHECK (category IN (1, 2)),
                CONSTRAINT item_types_code_check CHECK (code >= 100),
                CONSTRAINT item_types_name_check CHECK (length(btrim(name)) > 0),
                CONSTRAINT item_types_status_check CHECK (status IN (1, 2)),
                CONSTRAINT item_types_code_unique UNIQUE (school_id, category, code)
            )
        ');
        DB::statement('CREATE UNIQUE INDEX item_types_active_name ON grading.item_types (school_id, category, lower(name)) WHERE status = 1');
        DB::statement('CREATE TRIGGER item_types_no_delete BEFORE DELETE ON grading.item_types FOR EACH ROW EXECUTE FUNCTION grading.reject_delete()');
        DB::statement('ALTER TABLE grading.item_types ENABLE ALWAYS TRIGGER item_types_no_delete');
        DB::statement('ALTER TABLE grading.item_types ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE grading.item_types FORCE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY item_types_school_isolation ON grading.item_types USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        if (DB::table('exams.assessment_plan_items')->whereNotNull('function_code')->orWhereNotNull('evaluation_type')->orWhere('component_type', '>=', 100)->exists()
            || DB::table('grading.item_types')->exists()) {
            throw new RuntimeException('Refusing to roll back: scheme items use functions or school types.');
        }
        DB::statement('DROP TABLE grading.item_types');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_evaluation_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_function_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_component_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_component_check CHECK (component_type IS NULL OR component_type BETWEEN 1 AND 13 OR component_type = 99)');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_aggregation_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_aggregation_check CHECK (aggregation IS NULL OR aggregation IN (1, 2, 3))');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP COLUMN function_code, DROP COLUMN function_arg, DROP COLUMN evaluation_type');
    }
};
