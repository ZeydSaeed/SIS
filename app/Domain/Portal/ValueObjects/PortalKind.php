<?php

namespace App\Domain\Portal\ValueObjects;

/**
 * «البوابات الأكاديمية» (PD-038): a page opened by the ID code alone — the student's, the teacher's, and (DEC-088) the
 * exam committee's desk, opened with the member's own teacher code. `holderType()` is the code's holder type in
 * `security.id_codes` (1 student, 2 teacher), so a code opens only the portals of its kind; the value keeps each
 * portal's remembered devices apart.
 */
enum PortalKind: int
{
    case Student = 1;
    case Teacher = 2;
    case Committee = 3;

    public function slug(): string
    {
        return match ($this) {
            self::Student => 'student',
            self::Teacher => 'teacher',
            self::Committee => 'committee',
        };
    }

    public function holderType(): int
    {
        return $this === self::Student ? 1 : 2;
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->slug() === $slug) {
                return $case;
            }
        }

        return null;
    }
}
