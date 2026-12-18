<?php

namespace App\Domain\Portal\Services;

/**
 * The ID code as people type it (cyber_security's rule, PD-038): any case, with or without the dash, with spaces or
 * underscores, in Arabic-Indic or Persian digits. Returns the registry's form `XXXX-XXXX`, or null when the input
 * cannot be a code (so nothing else is looked up).
 */
final class PortalCodeNormalizer
{
    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function normalize(string $input): ?string
    {
        if (strlen($input) > 64) {
            return null;
        }
        $plain = strtoupper(strtr($input, self::DIGITS));
        $plain = (string) preg_replace('/[\s\-_]+/u', '', $plain);
        // Eight letters/digits holding a letter — an older code may begin with a digit (PD-039, e.g. `86VT-AMNC`).
        if (preg_match('/^(?=.*[A-Z])[A-Z0-9]{8}$/', $plain) !== 1) {
            return null;
        }

        return substr($plain, 0, 4).'-'.substr($plain, 4);
    }
}
