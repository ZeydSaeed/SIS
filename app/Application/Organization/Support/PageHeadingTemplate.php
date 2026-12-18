<?php

namespace App\Application\Organization\Support;

use InvalidArgumentException;

/**
 * «ترويسة الصفحات» (owner's request, 2026-12-05; every page since 2026-12-18): the school's one page heading laid out
 * like a Word header — text boxes placed freely (x % of the width, y px from the top, width %), each with its font,
 * size, weight, alignment and colour, inside margins, on a fill with a frame (colour, width, kind). Stored as data,
 * never as HTML: the page renders the text escaped. Tokens such as {الصف} are filled by the page that shows it.
 */
final class PageHeadingTemplate
{
    public const FONTS = ['Segoe UI', 'Tahoma', 'Calibri', 'Aptos'];

    public const ALIGNS = ['right', 'center', 'left', 'justify'];

    public const BORDER_STYLES = ['solid', 'dashed', 'dotted', 'double'];

    private const MAX_BOXES = 40;

    private const DEFAULT_FILL = '#ffffff';

    private const DEFAULT_BORDER_COLOR = '#1b263b';

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> the clean template
     *
     * @throws InvalidArgumentException when a value is outside the template's rules
     */
    public static function normalize(array $input): array
    {
        $boxes = $input['boxes'] ?? null;
        if (! is_array($boxes) || count($boxes) > self::MAX_BOXES) {
            throw new InvalidArgumentException('page_heading.invalid');
        }
        $margins = (array) ($input['margins'] ?? []);
        // «تنسيق الشكل» (owner's request, 2026-12-18): a background fill (null = no colour) and the frame's colour
        // (the frame itself on/off stays `border`). A template saved before keeps its look: white fill, Oxford frame.
        $fill = array_key_exists('fill', $input) ? $input['fill'] : self::DEFAULT_FILL;
        $borderColor = $input['borderColor'] ?? self::DEFAULT_BORDER_COLOR;
        $borderStyle = $input['borderStyle'] ?? 'solid';
        if (! in_array($borderStyle, self::BORDER_STYLES, true)) {
            throw new InvalidArgumentException('page_heading.invalid');
        }
        if (($fill !== null && (! is_string($fill) || preg_match('/^#[0-9a-f]{6}$/i', $fill) !== 1))
            || ! is_string($borderColor) || preg_match('/^#[0-9a-f]{6}$/i', $borderColor) !== 1) {
            throw new InvalidArgumentException('page_heading.invalid');
        }
        $clean = [];
        $ids = [];
        foreach (array_values($boxes) as $b) {
            if (! is_array($b)) {
                throw new InvalidArgumentException('page_heading.invalid');
            }
            $id = (string) ($b['id'] ?? '');
            $text = (string) ($b['text'] ?? '');
            $font = (string) ($b['font'] ?? 'Segoe UI');
            $align = (string) ($b['align'] ?? 'right');
            $color = (string) ($b['color'] ?? '#0d1b2a');
            if (preg_match('/^[a-z0-9-]{1,24}$/', $id) !== 1 || isset($ids[$id]) || mb_strlen($text) > 500
                || ! in_array($font, self::FONTS, true) || ! in_array($align, self::ALIGNS, true) || preg_match('/^#[0-9a-f]{6}$/i', $color) !== 1) {
                throw new InvalidArgumentException('page_heading.invalid');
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
            'borderColor' => strtolower($borderColor),
            'borderWidth' => self::clamp($input['borderWidth'] ?? 1.5, 0.5, 8),
            'borderStyle' => $borderStyle,
            'fill' => $fill === null ? null : strtolower($fill),
            'boxes' => $clean,
        ];
    }

    private static function clamp(mixed $value, float $min, float $max): float
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('page_heading.invalid');
        }

        return round(max($min, min($max, (float) $value)), 2);
    }
}
