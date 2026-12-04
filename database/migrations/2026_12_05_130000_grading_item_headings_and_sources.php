<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «مخططات الدرجات» (owner's request, 2026-12-04):
 * - «عنوان»: a calculated-kind item without aggregation is a heading — it only groups the items under it.
 * - `sources`: a computed item may take its inputs from chosen items anywhere in the scheme (ids of the same plan),
 *   e.g. «السعي السنوي» = average of «معدل الفصل الأول», «نصف السنة», «معدل الفصل الثاني».
 * - `is_final`: the item whose mark is the subject's final mark (one per scheme).
 * Additive: existing rows keep their aggregation and get no sources.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD COLUMN sources JSONB, ADD COLUMN is_final BOOLEAN NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_group_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_group_check CHECK (kind <> 1 OR (exam_type_id IS NULL AND delivery_mode IS NULL))');
        DB::statement("ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_sources_check CHECK (sources IS NULL OR (jsonb_typeof(sources) = 'array' AND kind = 1 AND aggregation IS NOT NULL))");
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_final_check CHECK (NOT is_final OR (kind = 2 OR (kind = 1 AND aggregation IS NOT NULL)))');
        DB::statement('CREATE UNIQUE INDEX assessment_plan_items_one_final ON exams.assessment_plan_items (plan_id) WHERE is_final');
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        if (DB::table('exams.assessment_plan_items')->whereNotNull('sources')->orWhere('is_final', true)->orWhere(fn ($q) => $q->where('kind', 1)->whereNull('aggregation'))->exists()) {
            throw new RuntimeException('Refusing to roll back: headings, sources or a final item exist.');
        }
        DB::statement('DROP INDEX exams.assessment_plan_items_one_final');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_final_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_sources_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_group_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_group_check CHECK (kind <> 1 OR (aggregation IS NOT NULL AND exam_type_id IS NULL AND delivery_mode IS NULL))');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP COLUMN sources, DROP COLUMN is_final');
    }
};
