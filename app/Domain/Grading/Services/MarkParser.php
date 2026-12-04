<?php

namespace App\Domain\Grading\Services;

use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\MarkState;

/**
 * Reads one typed / pasted gradebook cell: a number (Arabic-Indic digits and «٫» accepted), «غ» / «غائب» / "a" =
 * absent (counts 0), «م» / «ع» / «مجاز» / "e" = absent with an excuse (left out of averages), empty = nothing.
 * Decimals use bcmath strings with two places (no floats).
 */
final class MarkParser
{
    private const ABSENT = ['غ', 'غائب', 'غياب', 'a', 'abs', 'absent'];

    private const EXCUSED = ['م', 'ع', 'مجاز', 'معذور', 'عذر', 'e', 'exc', 'excused'];

    public static function parse(?string $raw, string $max): Mark
    {
        $value = self::normalize($raw);
        if ($value === '') {
            return Mark::missing();
        }
        $lower = mb_strtolower($value);
        if (in_array($lower, self::ABSENT, true)) {
            return new Mark(MarkState::Absent, null);
        }
        if (in_array($lower, self::EXCUSED, true)) {
            return new Mark(MarkState::Excused, null);
        }
        if (preg_match('/^\d{1,4}(\.\d{1,2})?$/', $value) !== 1) {
            throw GradingException::invalidMark();
        }
        $score = bcadd($value, '0', 2);
        if (bccomp($score, $max, 2) > 0) {
            throw GradingException::aboveMaximum();
        }

        return new Mark(MarkState::Scored, $score);
    }

    private static function normalize(?string $raw): string
    {
        $value = trim((string) $raw);
        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', ',' => '.', '،' => '.',
        ]);

        return $value;
    }
}
