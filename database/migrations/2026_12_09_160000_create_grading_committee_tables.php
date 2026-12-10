<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «اللجنة الامتحانية» (owner's request, 2026-12-09 — PD-013, PD-016). Additive, schema `grading`; every table carries
 * school_id with FORCE RLS (as the grading tables); nothing is deleted: a committee is dissolved, a member's role
 * ended, a deadline cancelled, an extension revoked; audits and notices are append-only.
 *
 *  - committees / committee_members: the year's committees (examination / audit) and their members' dated roles.
 *  - entry_deadlines / deadline_extensions: when marks may be entered and handed in (by period, subject, class or
 *    section), and the teachers given more time. GradebookService refuses a teacher's save after the deadline.
 *  - sheet_audits: the committee's checking of a gradebook sheet (as it is / needs correction) with its note.
 *  - committee_notices / committee_notice_recipients: what the committee tells the teachers, and who read it.
 */
return new class extends Migration
{
    private const SCHOOL_POLICY = "
        NULLIF(current_setting('app.current_school_id', true), '') IS NOT NULL
        AND school_id = NULLIF(current_setting('app.current_school_id', true), '')::BIGINT
    ";

    private const TABLES = ['committees', 'committee_members', 'entry_deadlines', 'deadline_extensions', 'sheet_audits', 'committee_notices', 'committee_notice_recipients'];

    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }

        DB::statement('
            CREATE TABLE grading.committees (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL REFERENCES organization.schools(id) ON DELETE RESTRICT,
                academic_year_id BIGINT NOT NULL REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                name VARCHAR(150) NOT NULL,
                kind SMALLINT NOT NULL DEFAULT 1,
                decree_no VARCHAR(60),
                formed_on DATE NOT NULL DEFAULT CURRENT_DATE,
                status SMALLINT NOT NULL DEFAULT 1,
                notes VARCHAR(1000),
                created_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT committees_kind_check CHECK (kind IN (1, 2)),
                CONSTRAINT committees_status_check CHECK (status IN (1, 2)),
                CONSTRAINT committees_id_school_unique UNIQUE (id, school_id)
            )
        ');
        DB::statement('CREATE INDEX committees_school_year_index ON grading.committees (school_id, academic_year_id)');

        DB::statement('
            CREATE TABLE grading.committee_members (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                committee_id BIGINT NOT NULL,
                teacher_id BIGINT REFERENCES teachers.teachers(id) ON DELETE RESTRICT,
                user_id BIGINT REFERENCES public.users(id) ON DELETE RESTRICT,
                role SMALLINT NOT NULL DEFAULT 3,
                effective_from DATE NOT NULL DEFAULT CURRENT_DATE,
                effective_to DATE,
                created_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                ended_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT committee_members_committee_fk FOREIGN KEY (committee_id, school_id) REFERENCES grading.committees(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT committee_members_person_check CHECK (teacher_id IS NOT NULL OR user_id IS NOT NULL),
                CONSTRAINT committee_members_role_check CHECK (role BETWEEN 1 AND 4)
            )
        ');
        DB::statement('CREATE INDEX committee_members_committee_index ON grading.committee_members (committee_id)');
        // One role in force per person and committee.
        DB::statement('CREATE UNIQUE INDEX committee_members_open_unique ON grading.committee_members (committee_id, COALESCE(teacher_id, 0), COALESCE(user_id, 0)) WHERE effective_to IS NULL');

        DB::statement('
            CREATE TABLE grading.entry_deadlines (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL REFERENCES organization.schools(id) ON DELETE RESTRICT,
                academic_year_id BIGINT NOT NULL REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                committee_id BIGINT,
                title VARCHAR(150) NOT NULL,
                item_id BIGINT REFERENCES exams.assessment_plan_items(id) ON DELETE RESTRICT,
                subject_id BIGINT REFERENCES curriculum.subjects(id) ON DELETE RESTRICT,
                class_id BIGINT REFERENCES enrollment.classes(id) ON DELETE RESTRICT,
                section_id BIGINT REFERENCES enrollment.sections(id) ON DELETE RESTRICT,
                opens_at TIMESTAMPTZ,
                closes_at TIMESTAMPTZ NOT NULL,
                submit_by TIMESTAMPTZ,
                status SMALLINT NOT NULL DEFAULT 1,
                note VARCHAR(1000),
                created_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                cancelled_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT entry_deadlines_committee_fk FOREIGN KEY (committee_id, school_id) REFERENCES grading.committees(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT entry_deadlines_window_check CHECK (opens_at IS NULL OR opens_at < closes_at),
                CONSTRAINT entry_deadlines_submit_check CHECK (submit_by IS NULL OR submit_by >= closes_at),
                CONSTRAINT entry_deadlines_status_check CHECK (status IN (1, 2)),
                CONSTRAINT entry_deadlines_id_school_unique UNIQUE (id, school_id)
            )
        ');
        // Every save of a teacher's marks looks up the year's active deadlines.
        DB::statement('CREATE INDEX entry_deadlines_lookup_index ON grading.entry_deadlines (school_id, academic_year_id) WHERE status = 1');

        DB::statement('
            CREATE TABLE grading.deadline_extensions (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                deadline_id BIGINT NOT NULL,
                teacher_id BIGINT NOT NULL REFERENCES teachers.teachers(id) ON DELETE RESTRICT,
                until TIMESTAMPTZ NOT NULL,
                reason VARCHAR(500) NOT NULL,
                status SMALLINT NOT NULL DEFAULT 1,
                granted_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                revoked_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT deadline_extensions_deadline_fk FOREIGN KEY (deadline_id, school_id) REFERENCES grading.entry_deadlines(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT deadline_extensions_status_check CHECK (status IN (1, 2))
            )
        ');
        DB::statement('CREATE INDEX deadline_extensions_lookup_index ON grading.deadline_extensions (deadline_id, teacher_id) WHERE status = 1');

        DB::statement('
            CREATE TABLE grading.sheet_audits (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                sheet_id BIGINT NOT NULL REFERENCES grading.gradebook_sheets(id) ON DELETE RESTRICT,
                committee_id BIGINT,
                verdict SMALLINT NOT NULL,
                note VARCHAR(1000),
                audited_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT sheet_audits_committee_fk FOREIGN KEY (committee_id, school_id) REFERENCES grading.committees(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT sheet_audits_verdict_check CHECK (verdict IN (1, 2)),
                CONSTRAINT sheet_audits_note_check CHECK (verdict = 1 OR note IS NOT NULL)
            )
        ');
        DB::statement('CREATE INDEX sheet_audits_sheet_index ON grading.sheet_audits (sheet_id, created_at DESC)');

        DB::statement('
            CREATE TABLE grading.committee_notices (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL REFERENCES organization.schools(id) ON DELETE RESTRICT,
                academic_year_id BIGINT NOT NULL REFERENCES academic.academic_years(id) ON DELETE RESTRICT,
                committee_id BIGINT,
                deadline_id BIGINT,
                kind SMALLINT NOT NULL DEFAULT 4,
                title VARCHAR(200) NOT NULL,
                body VARCHAR(2000) NOT NULL,
                sent_by BIGINT REFERENCES public.users(id) ON DELETE SET NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT committee_notices_committee_fk FOREIGN KEY (committee_id, school_id) REFERENCES grading.committees(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT committee_notices_deadline_fk FOREIGN KEY (deadline_id, school_id) REFERENCES grading.entry_deadlines(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT committee_notices_kind_check CHECK (kind BETWEEN 1 AND 4),
                CONSTRAINT committee_notices_id_school_unique UNIQUE (id, school_id)
            )
        ');
        DB::statement('CREATE INDEX committee_notices_school_year_index ON grading.committee_notices (school_id, academic_year_id, created_at DESC)');

        DB::statement('
            CREATE TABLE grading.committee_notice_recipients (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL,
                notice_id BIGINT NOT NULL,
                teacher_id BIGINT NOT NULL REFERENCES teachers.teachers(id) ON DELETE RESTRICT,
                read_at TIMESTAMPTZ,
                CONSTRAINT committee_notice_recipients_notice_fk FOREIGN KEY (notice_id, school_id) REFERENCES grading.committee_notices(id, school_id) ON DELETE RESTRICT,
                CONSTRAINT committee_notice_recipients_unique UNIQUE (notice_id, teacher_id)
            )
        ');
        // A teacher's inbox.
        DB::statement('CREATE INDEX committee_notice_recipients_teacher_index ON grading.committee_notice_recipients (teacher_id, read_at)');

        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE grading.{$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE grading.{$table} FORCE ROW LEVEL SECURITY");
            DB::statement('CREATE POLICY '.$table.'_school_isolation ON grading.'.$table.' USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');
        }
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        foreach (array_reverse(self::TABLES) as $table) {
            DB::statement("DROP TABLE IF EXISTS grading.{$table}");
        }
    }
};
