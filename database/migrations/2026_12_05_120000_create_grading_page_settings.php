<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «التنسيق الشرطي» (owner's request, 2026-12-04): settings of the «نظام الدرجات» pages, per school and year and key
 * (the marks' colour rules first). FORCE RLS on school_id; rows are replaced, never deleted.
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
            CREATE TABLE grading.page_settings (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL,
                key VARCHAR(40) NOT NULL,
                settings JSONB NOT NULL DEFAULT '{}'::jsonb,
                version INT NOT NULL DEFAULT 1,
                updated_by BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT page_settings_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT page_settings_year_fk FOREIGN KEY (academic_year_id) REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                CONSTRAINT page_settings_object_check CHECK (jsonb_typeof(settings) = 'object'),
                CONSTRAINT page_settings_unique UNIQUE (school_id, academic_year_id, key)
            )
        ");
        DB::statement('CREATE TRIGGER page_settings_no_delete BEFORE DELETE ON grading.page_settings FOR EACH ROW EXECUTE FUNCTION grading.reject_delete()');
        DB::statement('ALTER TABLE grading.page_settings ENABLE ALWAYS TRIGGER page_settings_no_delete');
        DB::statement('ALTER TABLE grading.page_settings ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE grading.page_settings FORCE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY page_settings_school_isolation ON grading.page_settings USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        if (DB::table('grading.page_settings')->exists()) {
            throw new RuntimeException('Refusing to drop grading.page_settings: settings exist.');
        }
        DB::statement('DROP TABLE grading.page_settings');
    }
};
