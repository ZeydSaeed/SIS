<?php

namespace App\Domain\Grading\Services;

/**
 * Exemption from the final exams (owner's rules, 2026-12-08 — DEC-080), shown on «النتائج النهائية للطلاب»:
 *
 * - «إعفاء فردي» in a subject: its yearly coursework («السعي السنوي» of the scheme) is above 89.
 * - «إعفاء عام»: every subject's final mark — the scheme's final mark («الدرجة النهائية» of the subject) — is above 75,
 *   and the student's average is above 90.
 *
 * Labels only: no exemption record is made and no mark changes. Marks are compared as shares of their maximum (a mark
 * out of 100 is itself). Pure: the caller reads the marks.
 */
final class ExamExemption
{
    /** «السعي السنوي» above this = an individual exemption in the subject. */
    public const INDIVIDUAL_ABOVE = '89';

    /** Every subject above this … */
    public const GENERAL_SUBJECT_ABOVE = '75';

    /** … and the average above this = a general exemption. */
    public const GENERAL_AVERAGE_ABOVE = '90';

    /** The scheme item whose mark is the yearly coursework (by its title in the scheme). */
    public const COURSEWORK_TITLE = 'السعي السنوي';

    public static function individual(?string $coursework, string $max = '100'): bool
    {
        return $coursework !== null && bccomp(self::percent($coursework, $max), self::INDIVIDUAL_ABOVE, 6) > 0;
    }

    /**
     * @param  list<array{final: ?string, max: string}>  $subjects  the counted subjects (a subject without a final mark —
     *                                                              excluded or incomplete — is left out)
     */
    public static function general(array $subjects, ?string $average): bool
    {
        if ($subjects === [] || $average === null || bccomp($average, self::GENERAL_AVERAGE_ABOVE, 6) <= 0) {
            return false;
        }
        foreach ($subjects as $s) {
            if ($s['final'] === null || bccomp(self::percent($s['final'], $s['max']), self::GENERAL_SUBJECT_ABOVE, 6) <= 0) {
                return false;
            }
        }

        return true;
    }

    private static function percent(string $mark, string $max): string
    {
        return bccomp($max, '0', 6) <= 0 ? '0' : bcdiv(bcmul($mark, '100', 6), $max, 6);
    }
}
