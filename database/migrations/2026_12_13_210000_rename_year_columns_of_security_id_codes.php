<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «الأرقام التعريفية» (owner's decision PP-007, 2026-12-13): the year a code was issued / a duty was assigned is a
 * label of when it happened, not data of that year. A code or a duty outlives its year (several classes, until
 * graduation, until a duty ends), so it must stay changeable after the year is closed. The columns are renamed so
 * the closed-year lock (PD-026: every table with `academic_year_id`) does not apply to them; the lock stays as it is
 * for every academic table. Rename only — no data changes; down() renames back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::statement('ALTER TABLE security.id_codes RENAME COLUMN academic_year_id TO issued_year_id');
        DB::statement('ALTER TABLE security.staff_duties RENAME COLUMN academic_year_id TO assigned_year_id');
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::statement('ALTER TABLE security.staff_duties RENAME COLUMN assigned_year_id TO academic_year_id');
        DB::statement('ALTER TABLE security.id_codes RENAME COLUMN issued_year_id TO academic_year_id');
    }
};
