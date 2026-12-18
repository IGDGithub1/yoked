<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/** An area someone wants extra work on. */
enum Focus: string implements Choice
{
    case Chest = 'chest';
    case Back = 'back';
    case Shoulders = 'shoulders';
    case Arms = 'arms';
    case Glutes = 'glutes';
    case Legs = 'legs';
    case Core = 'core';

    public function label(): string
    {
        return match ($this) {
            self::Chest     => 'Chest',
            self::Back      => 'Back',
            self::Shoulders => 'Shoulders',
            self::Arms      => 'Arms',
            self::Glutes    => 'Glutes',
            self::Legs      => 'Legs',
            self::Core      => 'Core',
        };
    }
}
