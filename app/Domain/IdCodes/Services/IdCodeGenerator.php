<?php

namespace App\Domain\IdCodes\Services;

/**
 * «الرقم التعريفي» — the cyber_security shape (ADR-0034 there; PD-012 here): XXXX-XXXX, the first character the
 * category's letter (any of A–Z, chosen in the settings), the other seven drawn from an alphabet without look-alikes
 * (no I, L, O, 0, 1). 31^7 ≈ 2.8 × 10^10 codes per letter.
 */
final class IdCodeGenerator
{
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public const LENGTH = 8;

    public function generate(string $prefix): string
    {
        $prefix = strtoupper($prefix);
        if (! self::isLetter($prefix)) {
            throw new \InvalidArgumentException('The prefix must be one Latin letter A–Z.');
        }
        $code = $prefix;
        $last = strlen(self::ALPHABET) - 1;
        for ($i = 1; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $last)];
        }

        return substr($code, 0, 4).'-'.substr($code, 4);
    }

    public static function isLetter(string $prefix): bool
    {
        return strlen($prefix) === 1 && str_contains(self::LETTERS, $prefix);
    }

    /**
     * Whether a code follows the current rule of its category: the category's letter, then seven characters of
     * the alphabet, shaped XXXX-XXXX. Older codes that do not are kept as they are — only shown as «قديم».
     */
    public static function follows(?string $code, string $prefix): bool
    {
        if ($code === null) {
            return false;
        }
        $alphabet = preg_quote(self::ALPHABET, '/');

        return preg_match('/^'.preg_quote(strtoupper($prefix), '/').'['.$alphabet.']{3}-['.$alphabet.']{4}$/', strtoupper(trim($code))) === 1;
    }
}
