<?php

namespace App\Domain\Enrollment\Services;

/**
 * A class with its section, every page alike (PD-029, owner's rule 2026-12-13): a class with a single section shows
 * alone — no «A». The same rule as `classSectionTextFor` in resources/js/lib/sis-class-section-options.ts.
 */
final class ClassSectionLabel
{
    public static function of(?string $className, ?string $sectionName, bool $soleSection, string $separator = ' '): string
    {
        $class = trim((string) $className);
        $section = trim((string) $sectionName);
        if ($section === '' || ($soleSection && $class !== '')) {
            return $class;
        }

        return $class === '' ? $section : $class.$separator.$section;
    }
}
