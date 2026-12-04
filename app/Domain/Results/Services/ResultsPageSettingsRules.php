<?php

namespace App\Domain\Results\Services;

use App\Domain\Results\Exceptions\ResultsPageSettingsException;

/**
 * Which «النتائج» pages store settings and what a stored value may be: a flat or nested object of scalars, booleans
 * and lists, at most 2000 keys in all and 64 KB as JSON (the pages own their meaning; the server keeps them).
 */
final class ResultsPageSettingsRules
{
    public const PAGES = ['entry-window', 'teacher-access', 'student-view', 'teacher-permissions', 'appeals', 'card-settings', 'teacher-view'];

    public static function page(string $page): string
    {
        if (! in_array($page, self::PAGES, true)) {
            throw ResultsPageSettingsException::unknownPage();
        }

        return $page;
    }

    /**
     * @param  array<mixed>  $settings
     * @return array<string, mixed>
     */
    public static function settings(array $settings): array
    {
        $count = 0;
        self::walk($settings, $count, 0);
        $json = json_encode($settings, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > 65536 || $count > 2000) {
            throw ResultsPageSettingsException::invalid();
        }

        return $settings;
    }

    /** @param  array<mixed>  $value */
    private static function walk(array $value, int &$count, int $depth): void
    {
        if ($depth > 4) {
            throw ResultsPageSettingsException::invalid();
        }
        foreach ($value as $key => $item) {
            $count++;
            if (! is_int($key) && (! is_string($key) || mb_strlen($key) > 80)) {
                throw ResultsPageSettingsException::invalid();
            }
            if (is_array($item)) {
                self::walk($item, $count, $depth + 1);
            } elseif (! (is_string($item) && mb_strlen($item) <= 500) && ! is_bool($item) && ! is_int($item) && ! is_float($item) && $item !== null) {
                throw ResultsPageSettingsException::invalid();
            }
        }
    }
}
