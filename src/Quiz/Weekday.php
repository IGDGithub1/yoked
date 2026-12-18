<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/** Days of the week, Monday first. */
enum Weekday: string implements Choice
{
    case Mon = 'mon';
    case Tue = 'tue';
    case Wed = 'wed';
    case Thu = 'thu';
    case Fri = 'fri';
    case Sat = 'sat';
    case Sun = 'sun';

    public function label(): string
    {
        return match ($this) {
            self::Mon => 'Monday',
            self::Tue => 'Tuesday',
            self::Wed => 'Wednesday',
            self::Thu => 'Thursday',
            self::Fri => 'Friday',
            self::Sat => 'Saturday',
            self::Sun => 'Sunday',
        };
    }

    /** ISO-8601 day number: Monday is 1, Sunday is 7. */
    public function iso(): int
    {
        return match ($this) {
            self::Mon => 1,
            self::Tue => 2,
            self::Wed => 3,
            self::Thu => 4,
            self::Fri => 5,
            self::Sat => 6,
            self::Sun => 7,
        };
    }
}
