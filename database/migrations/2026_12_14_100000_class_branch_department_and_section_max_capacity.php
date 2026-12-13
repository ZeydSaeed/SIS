<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «الصفوف والشعب» (owner's request, 2026-12-13):
 *
 * - enrollment.classes: `branch_id` + `department_id` (الفرع والاختصاص, from «الفروع والاختصاصات») and `description`.
 *   Nullable: classes made before keep none and show as «بلا اختصاص» until edited (owner's choice). A department
 *   needs its branch.
 * - enrollment.sections: `max_capacity` («الحد الأقصى» — enrollment is refused beyond it; beyond `capacity`, «السعة
 *   المسموح بها», it is allowed with a warning) and `description`.
 *
 * Additive only: no row changes; down() removes what up() added.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::statement('ALTER TABLE enrollment.classes ADD COLUMN branch_id BIGINT REFERENCES organization.branches(id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE enrollment.classes ADD COLUMN department_id BIGINT REFERENCES organization.departments(id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE enrollment.classes ADD COLUMN description TEXT');
        DB::statement('ALTER TABLE enrollment.classes ADD CONSTRAINT classes_department_needs_branch_check CHECK (department_id IS NULL OR branch_id IS NOT NULL)');
        DB::statement('ALTER TABLE enrollment.classes ADD CONSTRAINT classes_description_length_check CHECK (description IS NULL OR length(description) <= 1000)');

        DB::statement('ALTER TABLE enrollment.sections ADD COLUMN max_capacity SMALLINT');
        DB::statement('ALTER TABLE enrollment.sections ADD COLUMN description TEXT');
        DB::statement('ALTER TABLE enrollment.sections ADD CONSTRAINT sections_max_capacity_check CHECK (max_capacity IS NULL OR (max_capacity BETWEEN 1 AND 500 AND (capacity IS NULL OR max_capacity >= capacity)))');
        DB::statement('ALTER TABLE enrollment.sections ADD CONSTRAINT sections_description_length_check CHECK (description IS NULL OR length(description) <= 1000)');
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::statement('ALTER TABLE enrollment.sections DROP CONSTRAINT IF EXISTS sections_description_length_check');
        DB::statement('ALTER TABLE enrollment.sections DROP CONSTRAINT IF EXISTS sections_max_capacity_check');
        DB::statement('ALTER TABLE enrollment.sections DROP COLUMN IF EXISTS description');
        DB::statement('ALTER TABLE enrollment.sections DROP COLUMN IF EXISTS max_capacity');
        DB::statement('ALTER TABLE enrollment.classes DROP CONSTRAINT IF EXISTS classes_description_length_check');
        DB::statement('ALTER TABLE enrollment.classes DROP CONSTRAINT IF EXISTS classes_department_needs_branch_check');
        DB::statement('ALTER TABLE enrollment.classes DROP COLUMN IF EXISTS description');
        DB::statement('ALTER TABLE enrollment.classes DROP COLUMN IF EXISTS department_id');
        DB::statement('ALTER TABLE enrollment.classes DROP COLUMN IF EXISTS branch_id');
    }
};
