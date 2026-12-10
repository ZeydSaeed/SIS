<?php

namespace App\Application\Users\Support;

/**
 * A temporary password: 10 characters from letters and digits that cannot be mistaken for one another (no 0/O, 1/l/I),
 * always with a letter and a digit — easy to read out or copy, changed at the first sign-in.
 */
final class TemporaryPassword
{
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';

    private const DIGITS = '23456789';

    public static function make(int $length = 10): string
    {
        $all = self::LETTERS.self::DIGITS;
        $chars = [self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)]];
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        // Fisher–Yates with a secure source (shuffle() is not one).
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
