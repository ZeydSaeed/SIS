<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «البوابات الأكاديمية» (PD-038, owner's request 2026-12-18): «تذكّر هذا الجهاز» for the portals opened by the ID code
 * alone (student, teacher). One row per remembered browser: the cookie carries `selector.validator`; only a SHA-256 of
 * the validator is stored, and it is rotated on every use. The row is bound to the code that opened it (`id_code_id`):
 * when that code is replaced, revoked or expires, the device no longer opens the page.
 *
 * Rows are never deleted (FORCE RLS on school_id + a BEFORE DELETE reject trigger, as `security.id_codes`): forgetting a
 * device sets `revoked_at` + `revoke_reason`. Additive only; down() refuses while rows exist.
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
            CREATE TABLE security.portal_devices (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                school_id BIGINT NOT NULL REFERENCES organization.schools(id) ON DELETE RESTRICT,
                holder_type SMALLINT NOT NULL,
                holder_id BIGINT NOT NULL,
                id_code_id BIGINT NOT NULL REFERENCES security.id_codes(id) ON DELETE RESTRICT,
                selector CHAR(24) NOT NULL,
                validator_hash CHAR(64) NOT NULL,
                user_agent VARCHAR(255),
                expires_at TIMESTAMPTZ NOT NULL,
                last_used_at TIMESTAMPTZ,
                revoked_at TIMESTAMPTZ,
                revoke_reason SMALLINT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                CONSTRAINT portal_devices_holder_type_check CHECK (holder_type IN (1, 2, 3)),
                CONSTRAINT portal_devices_selector_check CHECK (selector ~ '^[a-f0-9]{24}$'),
                CONSTRAINT portal_devices_hash_check CHECK (validator_hash ~ '^[a-f0-9]{64}$'),
                CONSTRAINT portal_devices_revoked_check CHECK ((revoked_at IS NULL) = (revoke_reason IS NULL)),
                CONSTRAINT portal_devices_reason_check CHECK (revoke_reason IS NULL OR revoke_reason BETWEEN 1 AND 5)
            )
        ");
        // The cookie names its row by the selector (one lookup per visit).
        DB::statement('CREATE UNIQUE INDEX portal_devices_selector_unique ON security.portal_devices (selector)');
        // «نسيان الأجهزة المحفوظة» and the links page's count: a holder's devices still in use.
        DB::statement('CREATE INDEX portal_devices_holder_open_index ON security.portal_devices (school_id, holder_type, holder_id) WHERE revoked_at IS NULL');
        DB::statement("
            CREATE OR REPLACE FUNCTION security.reject_portal_devices_delete() RETURNS trigger AS \$\$
            BEGIN
                RAISE EXCEPTION 'security.portal_devices rows are history: revoke them instead of deleting' USING ERRCODE = 'P0001';
            END;
            \$\$ LANGUAGE plpgsql
        ");
        DB::statement('CREATE TRIGGER portal_devices_reject_delete BEFORE DELETE ON security.portal_devices FOR EACH ROW EXECUTE FUNCTION security.reject_portal_devices_delete()');
        DB::statement('ALTER TABLE security.portal_devices ENABLE ALWAYS TRIGGER portal_devices_reject_delete');
        DB::statement('ALTER TABLE security.portal_devices ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE security.portal_devices FORCE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY portal_devices_school_isolation ON security.portal_devices USING ('.self::SCHOOL_POLICY.') WITH CHECK ('.self::SCHOOL_POLICY.')');
    }

    public function down(): void
    {
        if (! SchemaHelper::isPostgreSql()) {
            return;
        }
        $count = DB::selectOne('SELECT COUNT(*) AS n FROM security.portal_devices');
        if ((int) ($count->n ?? 0) > 0) {
            throw new RuntimeException('Refusing to drop security.portal_devices: remembered devices exist.');
        }
        DB::statement('DROP TABLE security.portal_devices');
        DB::statement('DROP FUNCTION security.reject_portal_devices_delete()');
    }
};
