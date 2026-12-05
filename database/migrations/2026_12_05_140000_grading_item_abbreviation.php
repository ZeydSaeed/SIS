<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «رمز الاختصار» (owner's request, 2026-12-05): a short code of any scheme item (e.g. «ش 1» for الشهر الأول), shown
 * as the item's column heading in the tables. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        DB::statement('ALTER TABLE exams.assessment_plan_items ADD COLUMN abbreviation VARCHAR(20)');
        DB::statement("ALTER TABLE exams.assessment_plan_items ADD CONSTRAINT assessment_plan_items_abbreviation_check CHECK (abbreviation IS NULL OR length(btrim(abbreviation)) > 0)");
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP CONSTRAINT assessment_plan_items_abbreviation_check');
        DB::statement('ALTER TABLE exams.assessment_plan_items DROP COLUMN abbreviation');
    }
};
