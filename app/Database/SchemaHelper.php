<?php

namespace App\Database;

use Illuminate\Support\Facades\DB;

class SchemaHelper
{
    /**
     * @return list<string>
     */
    public static function schemas(): array
    {
        return [
            'organization',
            'academic',
            'vocational',
            'students',
            'guardians',
            'admission',
            'enrollment',
            'teachers',
            'curriculum',
            'timetable',
            'attendance',
            'exams',
            'results',
            'promotion',
            'transfers',
            'graduation',
            'certificates',
            'documents',
            'finance',
            'communication',
            'workflow',
            'security',
            'audit',
            'reports',
            'intelligence',
            // «الإجازات والغياب» (2026-10-18, migration `2026_10_18_120000_create_leave_schema`).
            'leave',
            // EXAMIS 7.3a question bank (2026-10-27, migration `2026_10_27_100000_create_bank_questions_and_versions`).
            'bank',
            // «نظام الدرجات» (2026-12-01, migration `2026_12_01_200000_create_grading_system`, ADR-026).
            'grading',
        ];
    }

    public static function isPostgreSql(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    public static function qualified(string $schema, string $table): string
    {
        return self::isPostgreSql()
            ? "{$schema}.{$table}"
            : "{$schema}_{$table}";
    }

    public static function createSchemas(): void
    {
        if (! self::isPostgreSql()) {
            return;
        }

        foreach (self::schemas() as $schema) {
            DB::statement("CREATE SCHEMA IF NOT EXISTS {$schema}");
        }
    }

    public static function dropSchemas(): void
    {
        app(ProtectedDatabaseGuard::class)->assertSafeForDestructiveOperations();

        if (! self::isPostgreSql()) {
            return;
        }

        foreach (array_reverse(self::schemas()) as $schema) {
            DB::statement("DROP SCHEMA IF EXISTS {$schema} CASCADE");
        }
    }
}
