<?php

namespace App\Domain\Users\Services;

/**
 * The rules of a user account's fields (pure; the handlers apply them before any write). Each check returns the error
 * code of the first broken rule, or null.
 */
final class AccountRules
{
    public const NAME_MAX = 150;

    public const PASSWORD_MIN = 8;

    /** Letters, digits, «.», «_» and «-»; 3–50 characters; stored lower-case (a teacher's code «T7SY-VU78» → «t7sy-vu78»). */
    public static function normalizeUsername(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public static function usernameError(string $normalized): ?string
    {
        return preg_match('/^[a-z0-9][a-z0-9._-]{2,49}$/', $normalized) === 1 ? null : 'users.errors.username_invalid';
    }

    /** Digits with an optional leading «+»; spaces and dashes are dropped. Empty = no number. */
    public static function normalizePhone(?string $value): ?string
    {
        $digits = preg_replace('/[\s\-()]/', '', (string) $value) ?? '';

        return $digits === '' ? null : $digits;
    }

    public static function phoneError(?string $normalized): ?string
    {
        return $normalized === null || preg_match('/^\+?[0-9]{7,15}$/', $normalized) === 1 ? null : 'users.errors.phone_invalid';
    }

    public static function normalizeStaffCode(?string $value): ?string
    {
        $code = mb_strtoupper(trim((string) $value));

        return $code === '' ? null : $code;
    }

    public static function staffCodeError(?string $normalized): ?string
    {
        return $normalized === null || preg_match('/^[A-Z0-9][A-Z0-9-]{1,29}$/', $normalized) === 1 ? null : 'users.errors.staff_code_invalid';
    }

    public static function normalizeEmail(?string $value): ?string
    {
        $email = mb_strtolower(trim((string) $value));

        return $email === '' ? null : $email;
    }

    public static function emailError(?string $normalized): ?string
    {
        return $normalized === null || filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false ? null : 'users.errors.email_invalid';
    }

    public static function nameError(string $name): ?string
    {
        $length = mb_strlen(trim($name));

        return $length >= 2 && $length <= self::NAME_MAX ? null : 'users.errors.name_invalid';
    }

    /** At least 8 characters with a letter and a digit. */
    public static function passwordError(string $password): ?string
    {
        return mb_strlen($password) >= self::PASSWORD_MIN && preg_match('/\pL/u', $password) === 1 && preg_match('/\d/', $password) === 1
            ? null
            : 'users.errors.password_weak';
    }
}
