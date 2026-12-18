<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «البوابات الأكاديمية» (PD-040, owner's request 2026-12-18): «دخل / لم يدخل» on the links page — when this code first
 * and last opened its portal (by the code or a remembered device). Kept on the code itself: a new code starts as «لم
 * يدخل». Additive (two nullable columns); the rewrite trigger guards only the code, holder and an ended status, so
 * stamping a visit is allowed. down() drops them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        DB::statement('ALTER TABLE security.id_codes ADD COLUMN portal_first_at TIMESTAMPTZ, ADD COLUMN portal_last_at TIMESTAMPTZ');
        DB::statement('ALTER TABLE security.id_codes ADD CONSTRAINT id_codes_portal_visit_check CHECK (portal_last_at IS NULL OR portal_first_at <= portal_last_at)');
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        DB::statement('ALTER TABLE security.id_codes DROP CONSTRAINT id_codes_portal_visit_check, DROP COLUMN portal_first_at, DROP COLUMN portal_last_at');
    }
};
