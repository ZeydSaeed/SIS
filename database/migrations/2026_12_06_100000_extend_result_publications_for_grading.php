<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DEC-077 phase 4 — results published to the students from «نظام الدرجات»: a section's calculated subject results
 * (grading.subject_results) as they stand at publishing, for one entry period of the scheme (assessment_item_id) or the
 * final result (null). Additive ALTER of results.result_publications: kind 'grading', one nullable column with its FK,
 * a scope CHECK (a section, no term / subject columns), the active-unique index and the immutability guard widened to
 * the new column. Nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::statement('ALTER TABLE results.result_publications ADD COLUMN assessment_item_id BIGINT');
        DB::statement('
            ALTER TABLE results.result_publications
            ADD CONSTRAINT result_publications_assessment_item_fk
                FOREIGN KEY (assessment_item_id) REFERENCES exams.assessment_plan_items(id) ON DELETE RESTRICT
        ');
        DB::statement('ALTER TABLE results.result_publications DROP CONSTRAINT result_publications_kind_check');
        DB::statement("
            ALTER TABLE results.result_publications
            ADD CONSTRAINT result_publications_kind_check CHECK (kind IN ('annual', 'gpa', 'term', 'transcript', 'grading')),
            ADD CONSTRAINT result_publications_grading_scope_check
                CHECK ((kind = 'grading' AND section_id IS NOT NULL) OR (kind <> 'grading' AND assessment_item_id IS NULL))
        ");
        DB::statement('DROP INDEX results.result_publications_active_scope_unique');
        DB::statement("
            CREATE UNIQUE INDEX result_publications_active_scope_unique
            ON results.result_publications (school_id, academic_year_id, class_id, COALESCE(section_id, 0), kind,
                COALESCE(term_id, 0), COALESCE(subject_id, 0), COALESCE(assessment_item_id, 0))
            WHERE status = 'published'
        ");
        DB::statement(self::guard(true));
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        // Publications are audit records and are never deleted: refuse to roll back while grading ones exist.
        if (DB::table('results.result_publications')->where('kind', 'grading')->exists()) {
            throw new RuntimeException('Grading publications exist; withdrawn rows cannot be deleted. Roll back by a reviewed data decision.');
        }
        DB::statement(self::guard(false));
        DB::statement('DROP INDEX results.result_publications_active_scope_unique');
        DB::statement('ALTER TABLE results.result_publications DROP CONSTRAINT result_publications_grading_scope_check, DROP CONSTRAINT result_publications_kind_check');
        DB::statement("ALTER TABLE results.result_publications ADD CONSTRAINT result_publications_kind_check CHECK (kind IN ('annual', 'gpa', 'term', 'transcript'))");
        DB::statement('ALTER TABLE results.result_publications DROP COLUMN assessment_item_id');
        DB::statement("
            CREATE UNIQUE INDEX result_publications_active_scope_unique
            ON results.result_publications (school_id, academic_year_id, class_id, COALESCE(section_id, 0), kind, COALESCE(term_id, 0), COALESCE(subject_id, 0))
            WHERE status = 'published'
        ");
    }

    /** The immutability guard (as in 2026_10_24_120000), with or without the new column frozen. */
    private static function guard(bool $withItem): string
    {
        $item = $withItem ? 'OR NEW.assessment_item_id IS DISTINCT FROM OLD.assessment_item_id' : '';

        return '
            CREATE OR REPLACE FUNCTION results.result_publications_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = \'DELETE\' THEN
                    RAISE EXCEPTION \'results.result_publications rows are never deleted: withdraw instead\';
                END IF;
                IF OLD.status = \'withdrawn\' THEN
                    RAISE EXCEPTION \'a withdrawn publication is final: publish again as a new row\';
                END IF;
                IF NEW.school_id <> OLD.school_id OR NEW.academic_year_id <> OLD.academic_year_id
                    OR NEW.class_id <> OLD.class_id OR NEW.section_id IS DISTINCT FROM OLD.section_id
                    OR NEW.kind <> OLD.kind OR NEW.source_fingerprint <> OLD.source_fingerprint
                    OR NEW.term_id IS DISTINCT FROM OLD.term_id OR NEW.subject_id IS DISTINCT FROM OLD.subject_id
                    '.$item.'
                    OR NEW.published_snapshot <> OLD.published_snapshot OR NEW.published_at <> OLD.published_at
                    OR NEW.participant_count <> OLD.participant_count THEN
                    RAISE EXCEPTION \'a publication snapshot is immutable: withdraw it and publish again\';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        ';
    }
};
