<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A closed (4) or archived (5) academic year is read-only in every module (owner's request, 2026-12-13): one trigger
 * on every table that carries `academic_year_id` refuses INSERT / UPDATE / DELETE of a row of such a year (an UPDATE
 * is checked on its old and its new year). The error text is the code `academic.year_locked`, which the application
 * turns into the page's message. academic.academic_years itself is not guarded — the year's state (reopening it)
 * and its colour stay changeable on «السنوات الدراسية».
 *
 * Child rows without their own `academic_year_id` (e.g. a section under a class) are covered through their parent
 * only where the write also touches the parent. A table added later with `academic_year_id` must get the trigger
 * too (AcademicYearLockTriggersPostgreSqlTest fails otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION academic.reject_locked_year_write()
            RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') AND OLD.academic_year_id IS NOT NULL
                   AND EXISTS (SELECT 1 FROM academic.academic_years y WHERE y.id = OLD.academic_year_id AND y.status IN (4, 5)) THEN
                    RAISE EXCEPTION 'academic.year_locked' USING ERRCODE = 'SY001',
                        DETAIL = format('%s.%s of a closed or archived academic year', TG_TABLE_SCHEMA, TG_TABLE_NAME);
                END IF;
                IF TG_OP IN ('INSERT', 'UPDATE') AND NEW.academic_year_id IS NOT NULL
                   AND EXISTS (SELECT 1 FROM academic.academic_years y WHERE y.id = NEW.academic_year_id AND y.status IN (4, 5)) THEN
                    RAISE EXCEPTION 'academic.year_locked' USING ERRCODE = 'SY001',
                        DETAIL = format('%s.%s of a closed or archived academic year', TG_TABLE_SCHEMA, TG_TABLE_NAME);
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);

        foreach (self::tables() as $table) {
            [$schema, $name] = $table;
            DB::statement(sprintf('DROP TRIGGER IF EXISTS academic_year_lock ON "%s"."%s"', $schema, $name));
            DB::statement(sprintf(
                'CREATE TRIGGER academic_year_lock BEFORE INSERT OR UPDATE OR DELETE ON "%s"."%s" FOR EACH ROW EXECUTE FUNCTION academic.reject_locked_year_write()',
                $schema,
                $name,
            ));
        }
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        foreach (self::tables() as [$schema, $name]) {
            DB::statement(sprintf('DROP TRIGGER IF EXISTS academic_year_lock ON "%s"."%s"', $schema, $name));
        }
        DB::statement('DROP FUNCTION IF EXISTS academic.reject_locked_year_write()');
    }

    /**
     * Every table (a partitioned one once, at its parent) with an `academic_year_id` column.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function tables(): array
    {
        return array_map(static fn (object $r): array => [(string) $r->s, (string) $r->t], DB::select("
            SELECT n.nspname AS s, c.relname AS t
            FROM pg_attribute a
            JOIN pg_class c ON c.oid = a.attrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE a.attname = 'academic_year_id' AND NOT a.attisdropped
              AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND n.nspname NOT IN ('pg_catalog', 'information_schema')
            ORDER BY 1, 2
        "));
    }
};
