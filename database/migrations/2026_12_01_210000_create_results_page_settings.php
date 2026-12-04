<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «النتائج» page settings (owner's request, 2026-12-01: «احفظها») — the settings of the results pages that were kept
 * on the page only (entry window, teacher access, student view, teacher permissions, appeals, card settings, teacher
 * view) stored per school, academic year and page, with an append-only history of every saved version.
 * Additive. FORCE RLS on school_id; nothing is deleted.
 */
return new class extends Migration
{
    private const PAGES = "'entry-window', 'teacher-access', 'student-view', 'teacher-permissions', 'appeals', 'card-settings', 'teacher-view'";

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
            CREATE TABLE results.page_settings (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL,
                page VARCHAR(40) NOT NULL,
                settings JSONB NOT NULL,
                version INT NOT NULL DEFAULT 1,
                updated_by BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT page_settings_school_fk FOREIGN KEY (school_id) REFERENCES organization.schools(id) ON DELETE RESTRICT,
                CONSTRAINT page_settings_year_fk FOREIGN KEY (academic_year_id) REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                CONSTRAINT page_settings_user_fk FOREIGN KEY (updated_by) REFERENCES public.users(id) ON DELETE SET NULL,
                CONSTRAINT page_settings_page_check CHECK (page IN ('.self::PAGES.")),
                CONSTRAINT page_settings_object_check CHECK (jsonb_typeof(settings) = 'object'),
                CONSTRAINT page_settings_version_check CHECK (version >= 1),
                CONSTRAINT page_settings_unique UNIQUE (school_id, academic_year_id, page),
                CONSTRAINT page_settings_id_school_unique UNIQUE (id, school_id)
            )
        ");
        DB::statement('
            CREATE TABLE results.page_setting_events (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                setting_id BIGINT NOT NULL,
                school_id BIGINT NOT NULL,
                page VARCHAR(40) NOT NULL,
                version INT NOT NULL,
                settings JSONB NOT NULL,
                actor_id BIGINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT page_setting_events_setting_fk FOREIGN KEY (setting_id, school_id) REFERENCES results.page_settings(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT page_setting_events_actor_fk FOREIGN KEY (actor_id) REFERENCES public.users(id) ON DELETE SET NULL
            )
        ');
        DB::statement('CREATE INDEX page_setting_events_setting_idx ON results.page_setting_events (setting_id, id)');

        DB::statement('
            CREATE FUNCTION results.page_settings_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = \'DELETE\' THEN
                    RAISE EXCEPTION \'results.% rows are never deleted\', TG_TABLE_NAME;
                END IF;
                IF TG_TABLE_NAME = \'page_setting_events\' THEN
                    RAISE EXCEPTION \'results.page_setting_events is append-only\';
                END IF;
                IF NEW.school_id <> OLD.school_id OR NEW.academic_year_id <> OLD.academic_year_id OR NEW.page <> OLD.page
                   OR NEW.version <> OLD.version + 1 THEN
                    RAISE EXCEPTION \'results.page_settings %: only the settings change, one version at a time\', OLD.id;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        ');
        foreach (['page_settings', 'page_setting_events'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_guard BEFORE UPDATE OR DELETE ON results.{$table} FOR EACH ROW EXECUTE FUNCTION results.page_settings_guard()");
            DB::statement("ALTER TABLE results.{$table} ENABLE ALWAYS TRIGGER {$table}_guard");
            DB::statement("ALTER TABLE results.{$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE results.{$table} FORCE ROW LEVEL SECURITY");
            DB::statement('CREATE POLICY '.$table.'_school_isolation ON results.'.$table.' USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');
        }
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        if (DB::table('results.page_settings')->exists()) {
            throw new RuntimeException('Refusing to drop results.page_settings: saved settings exist.');
        }
        DB::statement('DROP TABLE IF EXISTS results.page_setting_events');
        DB::statement('DROP TABLE IF EXISTS results.page_settings');
        DB::statement('DROP FUNCTION IF EXISTS results.page_settings_guard()');
    }
};
