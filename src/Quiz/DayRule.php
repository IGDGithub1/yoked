<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * How strictly a program keeps to the days someone picked.
 *
 * - Only: nothing goes on any other day.
 * - Mostly: lifting and cardio days stay on the picked days; optional extras (easy cardio when
 *   the picked days are full, a bonus session in the hardest week) may go on another day.
 * - Any: the picked days come first, but sessions may move to other days for better rest.
 */
enum DayRule: string implements Described
{
    case Only = 'only';
    case Mostly = 'mostly';
    case Any = 'any';

    public function label(): string
    {
        return match ($this) {
            self::Only   => 'Only these days',
            self::Mostly => 'Mostly these days',
            self::Any    => 'Any day, these first',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Only   => 'Nothing goes on any other day.',
            self::Mostly => 'Your sessions stay on these days. Now and then an optional extra goes on another day, such as a bonus session in your hardest week.',
            self::Any    => 'These days come first, but sessions can move to another day to give you better rest.',
        };
    }
}
