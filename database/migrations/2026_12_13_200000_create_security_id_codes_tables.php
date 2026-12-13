<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «الأرقام التعريفية» (owner's request, 2026-12-13 — the cyber_security mechanism: XXXX-XXXX from an alphabet
 * without look-alikes, the first letter telling the holder's kind):
 *
 * - security.id_code_categories: each kind of holder of a school — students, teachers, and the duties the school
 *   enters itself (رئيس القسم، عضو اللجنة الامتحانية، معاون…) — with its first letter (A–Z, one category per letter)
 *   and how long a code stays valid (until revoked / N months / N academic years / until the holder leaves).
 * - security.staff_duties: a person's duty (a teacher, an account or an HR employee) — dated, never deleted; ending
 *   it sets effective_to.
 * - security.id_codes: every code ever issued, kept as history (a code is never reused). One active code per holder;
 *   the active student / teacher code is also written to students.student_code / teachers.employee_code, so every
 *   page keeps showing it. Codes made before this table stay as they are (no backfill).
 *
 * Additive only: no existing column or row changes; down() removes what up() added.
 */
return new class extends Migration
{
    private const SCHOOL_POLICY = "
        NULLIF(current_setting('app.current_school_id', true), '') IS NOT NULL
        AND school_id = NULLIF(current_setting('app.current_school_id', true), '')::BIGINT
    ";

    private const TABLES = ['id_code_categories', 'staff_duties', 'id_codes'];

    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::statement('
            CREATE TABLE security.id_code_categories (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL REFERENCES organization.schools(id) ON DELETE RESTRICT,
                kind SMALLINT NOT NULL,
                name VARCHAR(100) NOT NULL,
                prefix CHAR(1) NOT NULL,
                role_code VARCHAR(50),
                validity_mode SMALLINT NOT NULL DEFAULT 1,
                validity_value SMALLINT,
                renew_on_promotion BOOLEAN NOT NULL DEFAULT false,
                status SMALLINT NOT NULL DEFAULT 1,
                created_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                updated_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT id_code_categories_kind_check CHECK (kind IN (1, 2, 3)),
                CONSTRAINT id_code_categories_name_check CHECK (length(btrim(name)) > 0),
                CONSTRAINT id_code_categories_prefix_check CHECK (prefix ~ \'^[A-Z]$\'),
                CONSTRAINT id_code_categories_mode_check CHECK (validity_mode IN (1, 2, 3, 4)),
                CONSTRAINT id_code_categories_value_check CHECK (
                    (validity_mode IN (2, 3) AND validity_value BETWEEN 1 AND 120)
                    OR (validity_mode IN (1, 4) AND validity_value IS NULL)
                ),
                CONSTRAINT id_code_categories_promotion_check CHECK (kind = 1 OR NOT renew_on_promotion),
                CONSTRAINT id_code_categories_status_check CHECK (status IN (1, 2)),
                CONSTRAINT id_code_categories_id_school_unique UNIQUE (id, school_id)
            )
        ');
        // One active category per letter, and one active category for the students and one for the teachers.
        DB::statement('CREATE UNIQUE INDEX id_code_categories_prefix_unique ON security.id_code_categories (school_id, prefix) WHERE status = 1');
        DB::statement('CREATE UNIQUE INDEX id_code_categories_kind_unique ON security.id_code_categories (school_id, kind) WHERE status = 1 AND kind IN (1, 2)');

        // Every school starts with the two fixed categories, both «until revoked» (as codes behave today): S, T.
        // Written before RLS is switched on, so it works for a table owner that is not a superuser.
        DB::statement("
            INSERT INTO security.id_code_categories (school_id, kind, name, prefix)
            SELECT s.id, k.kind, k.name, k.prefix
            FROM organization.schools s
            CROSS JOIN (VALUES (1, 'الطلاب', 'S'), (2, 'المدرسون', 'T')) AS k(kind, name, prefix)
        ");

        DB::statement('
            CREATE TABLE security.staff_duties (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                category_id BIGINT NOT NULL,
                academic_year_id BIGINT NOT NULL REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                teacher_id BIGINT REFERENCES teachers.teachers(id) ON DELETE RESTRICT,
                user_id BIGINT REFERENCES public.users(id) ON DELETE RESTRICT,
                employee_id BIGINT REFERENCES hr.employees(id) ON DELETE RESTRICT,
                title VARCHAR(150),
                effective_from DATE NOT NULL DEFAULT CURRENT_DATE,
                effective_to DATE,
                created_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                ended_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT staff_duties_category_fk FOREIGN KEY (category_id, school_id) REFERENCES security.id_code_categories(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT staff_duties_person_check CHECK (num_nonnulls(teacher_id, user_id, employee_id) = 1),
                CONSTRAINT staff_duties_dates_check CHECK (effective_to IS NULL OR effective_to >= effective_from)
            )
        ');
        DB::statement('CREATE INDEX staff_duties_school_index ON security.staff_duties (school_id, effective_to)');
        DB::statement('CREATE UNIQUE INDEX staff_duties_open_unique ON security.staff_duties (category_id, COALESCE(teacher_id, 0), COALESCE(user_id, 0), COALESCE(employee_id, 0)) WHERE effective_to IS NULL');

        DB::statement('
            CREATE TABLE security.id_codes (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                category_id BIGINT NOT NULL,
                holder_type SMALLINT NOT NULL,
                holder_id BIGINT NOT NULL,
                code VARCHAR(30) NOT NULL,
                previous_code VARCHAR(50),
                academic_year_id BIGINT REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                status SMALLINT NOT NULL DEFAULT 1,
                valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
                valid_until DATE,
                issued_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                issued_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                end_reason SMALLINT,
                ended_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                ended_at TIMESTAMPTZ,
                CONSTRAINT id_codes_category_fk FOREIGN KEY (category_id, school_id) REFERENCES security.id_code_categories(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT id_codes_holder_type_check CHECK (holder_type IN (1, 2, 3)),
                CONSTRAINT id_codes_code_check CHECK (code ~ \'^[A-Z][A-Z0-9]{3}-[A-Z0-9]{4}$\'),
                CONSTRAINT id_codes_status_check CHECK (status IN (1, 2, 3, 4)),
                CONSTRAINT id_codes_end_reason_check CHECK (end_reason IS NULL OR end_reason BETWEEN 1 AND 5),
                CONSTRAINT id_codes_ended_check CHECK ((status = 1) = (ended_at IS NULL)),
                CONSTRAINT id_codes_dates_check CHECK (valid_until IS NULL OR valid_until >= valid_from)
            )
        ');
        // A code is never given twice, even after it ended.
        DB::statement('CREATE UNIQUE INDEX id_codes_code_unique ON security.id_codes (code)');
        DB::statement('CREATE UNIQUE INDEX id_codes_active_holder_unique ON security.id_codes (holder_type, holder_id) WHERE status = 1');
        DB::statement('CREATE INDEX id_codes_school_holder_index ON security.id_codes (school_id, holder_type, status)');

        DB::statement('
            CREATE OR REPLACE FUNCTION security.reject_id_codes_delete() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION \'% rows are history: end them instead of deleting\', TG_TABLE_NAME USING ERRCODE = \'P0001\';
            END;
            $$ LANGUAGE plpgsql
        ');
        DB::statement('
            CREATE OR REPLACE FUNCTION security.reject_id_code_rewrite() RETURNS trigger AS $$
            BEGIN
                IF NEW.code IS DISTINCT FROM OLD.code OR NEW.holder_type IS DISTINCT FROM OLD.holder_type
                    OR NEW.holder_id IS DISTINCT FROM OLD.holder_id OR (OLD.status <> 1 AND NEW.status IS DISTINCT FROM OLD.status) THEN
                    RAISE EXCEPTION \'an issued code is not rewritten: end it and issue a new one\' USING ERRCODE = \'P0001\';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        ');

        foreach (self::TABLES as $table) {
            DB::statement("CREATE TRIGGER {$table}_reject_delete BEFORE DELETE ON security.{$table} FOR EACH ROW EXECUTE FUNCTION security.reject_id_codes_delete()");
            DB::statement("ALTER TABLE security.{$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE security.{$table} FORCE ROW LEVEL SECURITY");
            DB::statement('CREATE POLICY '.$table.'_school_isolation ON security.'.$table.' USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');
        }
        DB::statement('CREATE TRIGGER id_codes_reject_rewrite BEFORE UPDATE ON security.id_codes FOR EACH ROW EXECUTE FUNCTION security.reject_id_code_rewrite()');

    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        foreach (array_reverse(self::TABLES) as $table) {
            DB::statement("DROP TABLE IF EXISTS security.{$table}");
        }
        DB::statement('DROP FUNCTION IF EXISTS security.reject_id_code_rewrite()');
        DB::statement('DROP FUNCTION IF EXISTS security.reject_id_codes_delete()');
    }
};
