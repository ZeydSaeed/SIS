<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «مدير النظام» sends a gradebook sheet and approves it himself (owner's request, 2026-12-14 — PD-031). The four-eyes
 * CHECK stays for everyone else: a sheet approved by the one who submitted it must say so (`self_approved`), and only
 * the application's system-administrator rule sets that flag.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE grading.gradebook_sheets ADD COLUMN self_approved BOOLEAN NOT NULL DEFAULT FALSE');
        DB::statement('ALTER TABLE grading.gradebook_sheets DROP CONSTRAINT gradebook_sheets_four_eyes_check');
        DB::statement('ALTER TABLE grading.gradebook_sheets ADD CONSTRAINT gradebook_sheets_four_eyes_check
            CHECK (approved_by IS NULL OR submitted_by IS NULL OR approved_by <> submitted_by OR self_approved)');
        DB::statement('ALTER TABLE grading.gradebook_sheets ADD CONSTRAINT gradebook_sheets_self_approved_check
            CHECK (NOT self_approved OR (approved_by IS NOT NULL AND approved_by = submitted_by))');
    }

    public function down(): void
    {
        // Self-approved sheets are official records: they are not rewritten to go back.
        if (DB::table('grading.gradebook_sheets')->where('self_approved', true)->exists()) {
            throw new RuntimeException('Self-approved sheets exist; the strict four-eyes CHECK cannot be restored.');
        }
        DB::statement('ALTER TABLE grading.gradebook_sheets DROP CONSTRAINT gradebook_sheets_self_approved_check');
        DB::statement('ALTER TABLE grading.gradebook_sheets DROP CONSTRAINT gradebook_sheets_four_eyes_check');
        DB::statement('ALTER TABLE grading.gradebook_sheets ADD CONSTRAINT gradebook_sheets_four_eyes_check
            CHECK (approved_by IS NULL OR submitted_by IS NULL OR approved_by <> submitted_by)');
        DB::statement('ALTER TABLE grading.gradebook_sheets DROP COLUMN self_approved');
    }
};
