<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Quiz\Choice;

/**
 * Sex, asked only for the resting-calorie formula, which differs by sex. "Prefer not to say"
 * takes the formula halfway between.
 */
enum Sex: string implements Choice
{
    case Male = 'male';
    case Female = 'female';
    case Unsaid = 'unsaid';

    public function label(): string
    {
        return match ($this) {
            self::Male   => 'Male',
            self::Female => 'Female',
            self::Unsaid => 'Prefer not to say',
        };
    }

    /** The last term of the Mifflin–St Jeor formula, in kcal. */
    public function constant(): int
    {
        return match ($this) {
            self::Male   => 5,
            self::Female => -161,
            self::Unsaid => -78,
        };
    }
}
