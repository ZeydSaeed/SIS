<?php

namespace App\Domain\Users\ValueObjects;

/** A user account's state: only an active account signs in (an inactive one is kept, never deleted). */
enum UserStatus: int
{
    case Active = 1;
    case Inactive = 2;
}
