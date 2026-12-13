<?php

namespace App\Domain\IdCodes\ValueObjects;

/** Who holds a «الرقم التعريفي»: a student, a teacher, or a duty a person holds (رئيس القسم، عضو اللجنة…). */
enum IdCodeKind: int
{
    case Student = 1;
    case Teacher = 2;
    case Duty = 3;

    public function slug(): string
    {
        return match ($this) {
            self::Student => 'students',
            self::Teacher => 'teachers',
            self::Duty => 'duties',
        };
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
