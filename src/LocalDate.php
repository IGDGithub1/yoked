<?php

declare(strict_types=1);

namespace Yoked;

/**
 * A date on someone's own calendar, as the phone sends it: YYYY-MM-DD.
 */
final class LocalDate
{
    /** The date if $value is a real one, such as 2027-01-04; null otherwise (30 February too). */
    public static function parse(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
