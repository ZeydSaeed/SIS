<?php

namespace App\Domain\IdCodes\Services;

use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use App\Domain\IdCodes\ValueObjects\ValidityMode;

/** The rules of a category of codes; returns an error code, or null when it may be saved. */
final class IdCodeCategoryRules
{
    public const MAX_NAME = 100;

    public const MAX_VALUE = 120;

    public static function rejection(int $kind, string $name, string $prefix, int $mode, ?int $value, bool $renewOnPromotion): ?string
    {
        $validityMode = ValidityMode::tryFrom($mode);

        return match (true) {
            IdCodeKind::tryFrom($kind) === null => 'idcodes.category_kind_invalid',
            $name === '' || mb_strlen($name) > self::MAX_NAME => 'idcodes.category_name_invalid',
            ! IdCodeGenerator::isLetter($prefix) => 'idcodes.prefix_invalid',
            $validityMode === null => 'idcodes.validity_invalid',
            $validityMode->takesValue() && ($value === null || $value < 1 || $value > self::MAX_VALUE) => 'idcodes.validity_value_invalid',
            $renewOnPromotion && $kind !== IdCodeKind::Student->value => 'idcodes.promotion_students_only',
            default => null,
        };
    }
}
