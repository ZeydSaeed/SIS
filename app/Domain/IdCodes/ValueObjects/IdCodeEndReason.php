<?php

namespace App\Domain\IdCodes\ValueObjects;

/** Why a code ended. */
enum IdCodeEndReason: int
{
    case Replaced = 1;
    case Revoked = 2;
    /** Its validity period ran out. */
    case Expired = 3;
    /** The student moved on to a later academic year and the category renews codes on promotion. */
    case Promotion = 4;
    /** The holder left: a student graduated / withdrew, a teacher stopped, a duty ended. */
    case Left = 5;

    public function status(): IdCodeStatus
    {
        return match ($this) {
            self::Replaced => IdCodeStatus::Replaced,
            self::Revoked => IdCodeStatus::Revoked,
            default => IdCodeStatus::Expired,
        };
    }
}
