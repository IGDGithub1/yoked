<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Quiz\Choice;

/** How much someone moves outside the gym. Training days are counted separately. */
enum Movement: string implements Choice
{
    case Sitting = 'sitting';
    case Some = 'some';
    case Most = 'most';

    public function label(): string
    {
        return match ($this) {
            self::Sitting => 'Mostly sitting',
            self::Some    => 'On my feet some of the day',
            self::Most    => 'On my feet most of the day, or physical work',
        };
    }

    /** What resting calories are multiplied by before training days are added. */
    public function factor(): float
    {
        return match ($this) {
            self::Sitting => 1.2,
            self::Some    => 1.3,
            self::Most    => 1.45,
        };
    }
}
