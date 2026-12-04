<?php

namespace App\Domain\Academic\Exceptions;

use App\Domain\Shared\Exceptions\SisDomainException;

/** The terms of an academic year (shared by every school): what a save refuses. */
final class AcademicTermException extends SisDomainException
{
    public static function invalid(): self
    {
        return new self('Every term needs a code, a name, an order and dates (start on or before end).', 'academic.terms.invalid');
    }

    public static function duplicate(): self
    {
        return new self('Two terms share a code or an order.', 'academic.terms.duplicate');
    }

    public static function overlap(): self
    {
        return new self('Two terms of the year overlap.', 'academic.terms.overlap');
    }

    public static function outsideYear(): self
    {
        return new self('A term lies outside its academic year.', 'academic.terms.outside_year');
    }

    public static function inUse(): self
    {
        return new self('A term already used by grades, schemes, results or the timetable cannot be removed.', 'academic.terms.in_use');
    }

    public static function empty(): self
    {
        return new self('A year keeps at least one term.', 'academic.terms.empty');
    }
}
