<?php

namespace App\Domain\IdCodes\ValueObjects;

/** An issued code: in use, or ended (replaced by a new one, revoked, or past its validity). */
enum IdCodeStatus: int
{
    case Active = 1;
    case Replaced = 2;
    case Revoked = 3;
    case Expired = 4;
}
