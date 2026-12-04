<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «مخططات الدرجات» (owner's request, 2026-12-04):
 * - two states only: فعّال (2) / غير فعّال (1). A scheme is edited in place while inactive (no new version needed),
 *   is frozen while active, and moves freely between the two. Former «متقاعد» (3) rows become inactive.
 * - an inactive scheme may be deleted (the application refuses it while grades, sheets or results refer to it; the
 *   foreign keys refuse it too — no grade is ever orphaned).
 * - `scheme_type`: the scheme's type («نوع المخطط»), one of the listed types or a typed one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        DB::statement('ALTER TABLE exams.assessment_plans ADD COLUMN scheme_type VARCHAR(100)');
        $this->guard(<<<'SQL'
            IF TG_OP = 'DELETE' THEN
                IF OLD.status = 2 THEN
                    RAISE EXCEPTION 'exams.assessment_plans %: an active scheme is not deleted — deactivate it first', OLD.id;
                END IF;
                RETURN OLD;
            END IF;
            IF OLD.status = 2 AND NEW.status = 2 AND (
                NEW.school_id <> OLD.school_id OR NEW.academic_year_id <> OLD.academic_year_id
                OR NEW.code <> OLD.code OR NEW.name <> OLD.name OR NEW.version_no <> OLD.version_no
                OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
                OR NEW.pass_score IS DISTINCT FROM OLD.pass_score OR NEW.decimals <> OLD.decimals
                OR NEW.max_failed_subjects IS DISTINCT FROM OLD.max_failed_subjects
                OR NEW.decision_cap IS DISTINCT FROM OLD.decision_cap
                OR NEW.scheme_type IS DISTINCT FROM OLD.scheme_type
            ) THEN
                RAISE EXCEPTION 'assessment plan % is active: deactivate it to edit', OLD.id;
            END IF;
            IF NEW.status = 3 THEN
                RAISE EXCEPTION 'assessment plan %: a scheme is active or inactive', OLD.id;
            END IF;
            RETURN NEW;
            SQL);
        DB::table('exams.assessment_plans')->where('status', 3)->update(['status' => 1, 'updated_at' => DB::raw('NOW()')]);
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        $this->guard(<<<'SQL'
            IF TG_OP = 'DELETE' THEN
                IF OLD.status <> 1 THEN
                    RAISE EXCEPTION 'exams.assessment_plans %: only a draft is deleted — retire an active scheme instead', OLD.id;
                END IF;
                RETURN OLD;
            END IF;
            IF OLD.status <> 1 AND (
                NEW.school_id <> OLD.school_id OR NEW.academic_year_id <> OLD.academic_year_id
                OR NEW.code <> OLD.code OR NEW.name <> OLD.name OR NEW.version_no <> OLD.version_no
                OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
                OR NEW.pass_score IS DISTINCT FROM OLD.pass_score OR NEW.decimals <> OLD.decimals
                OR NEW.max_failed_subjects IS DISTINCT FROM OLD.max_failed_subjects
                OR NEW.decision_cap IS DISTINCT FROM OLD.decision_cap
            ) THEN
                RAISE EXCEPTION 'assessment plan % is frozen: create a new version instead', OLD.id;
            END IF;
            IF OLD.status = 3 AND NEW.status <> 3 THEN
                RAISE EXCEPTION 'a retired assessment plan cannot come back';
            END IF;
            IF OLD.status = 2 AND NEW.status = 1 THEN
                RAISE EXCEPTION 'an active assessment plan cannot return to draft';
            END IF;
            RETURN NEW;
            SQL);
        DB::statement('ALTER TABLE exams.assessment_plans DROP COLUMN IF EXISTS scheme_type');
    }

    private function guard(string $body): void
    {
        DB::unprepared("CREATE OR REPLACE FUNCTION exams.assessment_plans_guard() RETURNS trigger AS \$\$\nBEGIN\n{$body}\nEND;\n\$\$ LANGUAGE plpgsql");
    }
};
