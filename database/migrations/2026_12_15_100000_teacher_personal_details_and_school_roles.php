<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «المعلمون» from the school's staff sheet (owner's request, 2026-12-15):
 * - teachers.teachers: birth date, home address, phone and notes; `employee_code` («الرقم التعريفي») becomes optional —
 *   a teacher is added without one and gets it later from «الأرقام التعريفية» (UNIQUE still holds for the set codes).
 * - degree 7 ابتدائية and 8 متوسطة; teacher_schools.employment_type 6 أجر يومي.
 * - teacher_schools (per school and year): the post held («المنصب الموكل اليه») and the assigned subjects as written by
 *   the school when they are not (yet) linked to the curriculum.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE teachers.teachers ALTER COLUMN employee_code DROP NOT NULL');
        DB::statement('ALTER TABLE teachers.teachers
            ADD COLUMN birth_date DATE NULL,
            ADD COLUMN home_address VARCHAR(500) NULL,
            ADD COLUMN phone VARCHAR(30) NULL,
            ADD COLUMN notes VARCHAR(1000) NULL');
        DB::statement('ALTER TABLE teachers.teachers ADD CONSTRAINT teachers_birth_date_check CHECK (birth_date IS NULL OR birth_date > DATE \'1900-01-01\')');
        DB::statement('ALTER TABLE teachers.teachers DROP CONSTRAINT teachers_degree_check');
        DB::statement('ALTER TABLE teachers.teachers ADD CONSTRAINT teachers_degree_check CHECK (degree IS NULL OR (degree >= 1 AND degree <= 8))');

        DB::statement('ALTER TABLE teachers.teacher_schools
            ADD COLUMN position_title VARCHAR(255) NULL,
            ADD COLUMN assigned_subjects_text VARCHAR(500) NULL');
        DB::statement('ALTER TABLE teachers.teacher_schools DROP CONSTRAINT teacher_schools_employment_type_check');
        DB::statement('ALTER TABLE teachers.teacher_schools ADD CONSTRAINT teacher_schools_employment_type_check CHECK (employment_type IS NULL OR (employment_type >= 1 AND employment_type <= 6))');
    }

    public function down(): void
    {
        // Going back would lose the teachers added without a code or with the new values: refuse rather than rewrite them.
        if (DB::table('teachers.teachers')->whereNull('employee_code')->orWhereIn('degree', [7, 8])->exists()
            || DB::table('teachers.teacher_schools')->where('employment_type', 6)->exists()) {
            throw new RuntimeException('Teachers without a code, or with degree 7/8 or employment type 6, exist.');
        }
        DB::statement('ALTER TABLE teachers.teacher_schools DROP CONSTRAINT teacher_schools_employment_type_check');
        DB::statement('ALTER TABLE teachers.teacher_schools ADD CONSTRAINT teacher_schools_employment_type_check CHECK (employment_type IS NULL OR (employment_type >= 1 AND employment_type <= 5))');
        DB::statement('ALTER TABLE teachers.teacher_schools DROP COLUMN position_title, DROP COLUMN assigned_subjects_text');
        DB::statement('ALTER TABLE teachers.teachers DROP CONSTRAINT teachers_degree_check');
        DB::statement('ALTER TABLE teachers.teachers ADD CONSTRAINT teachers_degree_check CHECK (degree IS NULL OR (degree >= 1 AND degree <= 6))');
        DB::statement('ALTER TABLE teachers.teachers DROP CONSTRAINT teachers_birth_date_check');
        DB::statement('ALTER TABLE teachers.teachers DROP COLUMN birth_date, DROP COLUMN home_address, DROP COLUMN phone, DROP COLUMN notes');
        DB::statement('ALTER TABLE teachers.teachers ALTER COLUMN employee_code SET NOT NULL');
    }
};
