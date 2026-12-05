<?php

namespace App\Application\Grading\Support;

use App\Domain\Grading\Exceptions\GradingException;

/**
 * «ترويسة سجل الدرجات» (owner's request, 2026-12-05): a page heading laid out like a Word header — text boxes placed
 * freely (x % of the width, y px from the top, width %), each with its font, size, weight, alignment and colour, inside
 * margins. Stored as data, never as HTML: the page renders the text escaped. Tokens such as {الصف} are filled with the
 * register's place when shown.
 */
final class RegisterHeadingTemplate
{
    public const FONTS = ['Segoe UI', 'Tahoma', 'Calibri', 'Aptos'];

    public const ALIGNS = ['right', 'center', 'left', 'justify'];

    private const MAX_BOXES = 40;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> the clean template
     */
    public static function normalize(array $input): array
    {
        $boxes = $input['boxes'] ?? null;
        if (! is_array($boxes) || count($boxes) > self::MAX_BOXES) {
            throw GradingException::invalidInput();
        }
        $margins = (array) ($input['margins'] ?? []);
        $clean = [];
        $ids = [];
        foreach (array_values($boxes) as $b) {
            if (! is_array($b)) {
                throw GradingException::invalidInput();
            }
            $id = (string) ($b['id'] ?? '');
            $text = (string) ($b['text'] ?? '');
            $font = (string) ($b['font'] ?? 'Segoe UI');
            $align = (string) ($b['align'] ?? 'right');
            $color = (string) ($b['color'] ?? '#0d1b2a');
            if (preg_match('/^[a-z0-9-]{1,24}$/', $id) !== 1 || isset($ids[$id]) || mb_strlen($text) > 500
                || ! in_array($font, self::FONTS, true) || ! in_array($align, self::ALIGNS, true) || preg_match('/^#[0-9a-f]{6}$/i', $color) !== 1) {
                throw GradingException::invalidInput();
            }
            $ids[$id] = true;
            $clean[] = [
                'id' => $id,
                'text' => $text,
                'x' => self::clamp($b['x'] ?? 0, 0, 100),
                'y' => self::clamp($b['y'] ?? 0, 0, 600),
                'w' => self::clamp($b['w'] ?? 30, 3, 100),
                'font' => $font,
                'size' => (int) self::clamp($b['size'] ?? 14, 8, 48),
                'bold' => (bool) ($b['bold'] ?? false),
                'italic' => (bool) ($b['italic'] ?? false),
                'underline' => (bool) ($b['underline'] ?? false),
                'align' => $align,
                'color' => strtolower($color),
            ];
        }

        return [
            'height' => (int) self::clamp($input['height'] ?? 120, 30, 600),
            'margins' => [
                'top' => (int) self::clamp($margins['top'] ?? 10, 0, 120),
                'right' => (int) self::clamp($margins['right'] ?? 16, 0, 120),
                'bottom' => (int) self::clamp($margins['bottom'] ?? 10, 0, 120),
                'left' => (int) self::clamp($margins['left'] ?? 16, 0, 120),
            ],
            'border' => (bool) ($input['border'] ?? true),
            'boxes' => $clean,
        ];
    }

    private static function clamp(mixed $value, float $min, float $max): float
    {
        if (! is_numeric($value)) {
            throw GradingException::invalidInput();
        }

        return round(max($min, min($max, (float) $value)), 2);
    }
}
