<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «ترويسة الصفحات» (owner's request, 2026-12-18): the school's settings shared by every page, one row per school and
 * key — first `page_heading`, the one heading every page shows (single source; it was the gradebook's per-year
 * `grading.page_settings.register_heading`). FORCE RLS on school_id; rows are replaced (version + 1), never deleted.
 *
 * Data: each school's latest gradebook heading (any year) becomes its page heading. The grading rows stay as they are
 * (that table rejects deletes); nothing reads them any more.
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
            CREATE TABLE organization.page_settings (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                key VARCHAR(40) NOT NULL,
                settings JSONB NOT NULL DEFAULT '{}'::jsonb,
                version INT NOT NULL DEFAULT 1,
                updated_by BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT org_page_settings_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT org_page_settings_object_check CHECK (jsonb_typeof(settings) = 'object'),
                CONSTRAINT org_page_settings_version_check CHECK (version >= 1),
                CONSTRAINT org_page_settings_unique UNIQUE (school_id, key)
            )
        ");
        DB::statement("
            CREATE FUNCTION organization.reject_page_settings_delete() RETURNS trigger AS \$\$
            BEGIN
                RAISE EXCEPTION 'organization.page_settings rows are replaced, never deleted';
            END;
            \$\$ LANGUAGE plpgsql
        ");
        DB::statement('CREATE TRIGGER org_page_settings_no_delete BEFORE DELETE ON organization.page_settings FOR EACH ROW EXECUTE FUNCTION organization.reject_page_settings_delete()');
        DB::statement('ALTER TABLE organization.page_settings ENABLE ALWAYS TRIGGER org_page_settings_no_delete');
        DB::statement('ALTER TABLE organization.page_settings ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE organization.page_settings FORCE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY org_page_settings_school_isolation ON organization.page_settings USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');

        $this->copyGradebookHeadings();
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        if (DB::table('organization.page_settings')->exists()) {
            throw new RuntimeException('Refusing to drop organization.page_settings: settings exist.');
        }
        DB::statement('DROP TABLE organization.page_settings');
        DB::statement('DROP FUNCTION organization.reject_page_settings_delete()');
    }

    /** Each school's latest gradebook heading becomes its page heading; a short copy (RLS hiding rows) fails loudly. */
    private function copyGradebookHeadings(): void
    {
        $exists = DB::selectOne("SELECT to_regclass('grading.page_settings') IS NOT NULL AS present");
        if (! ($exists->present ?? false)) {
            return;
        }
        $expected = (int) DB::selectOne("SELECT COUNT(DISTINCT school_id) AS n FROM grading.page_settings WHERE key = 'register_heading'")->n;
        if ($expected === 0) {
            return;
        }
        $copied = DB::affectingStatement("
            INSERT INTO organization.page_settings (school_id, key, settings, updated_by)
            SELECT DISTINCT ON (school_id) school_id, 'page_heading', settings, updated_by
            FROM grading.page_settings
            WHERE key = 'register_heading'
            ORDER BY school_id, updated_at DESC, academic_year_id DESC
        ");
        if ($copied !== $expected) {
            throw new RuntimeException("Page heading copy incomplete: {$copied} of {$expected} schools (row-level security?).");
        }
    }
};
