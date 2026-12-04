<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «إدراج دالة» (owner's request, 2026-12-04): the conditional functions (IF, AND, OR, COUNTIF, SUMIF, AVERAGEIF,
 * MAXIFS, MINIFS) keep their condition in `function_params` (op, value %, then / else). Only with a function.
 * The school's types may now also rename or hide a built-in type (codes below 100: an override row of the school).
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD COLUMN function_params JSONB');
        DB::statement("ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_function_params_check CHECK (function_params IS NULL OR (function_code IS NOT NULL AND jsonb_typeof(function_params) = 'object'))");
        DB::statement('ALTER TABLE grading.item_types DROP CONSTRAINT item_types_code_check');
        DB::statement('ALTER TABLE grading.item_types ADD CONSTRAINT item_types_code_check CHECK (code >= 1)');
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        if (DB::table('exams.assessment_plan_items')->whereNotNull('function_params')->exists() || DB::table('grading.item_types')->where('code', '<', 100)->exists()) {
            throw new RuntimeException('Refusing to roll back: conditions or built-in type overrides exist.');
        }
        DB::statement('ALTER TABLE grading.item_types DROP CONSTRAINT item_types_code_check');
        DB::statement('ALTER TABLE grading.item_types ADD CONSTRAINT item_types_code_check CHECK (code >= 100)');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_function_params_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP COLUMN function_params');
    }
};
