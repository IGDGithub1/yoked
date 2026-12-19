<?php

declare(strict_types=1);

namespace Yoked\Workouts;

/**
 * Which band a set used. Colours differ from brand to brand, so the names say how hard it is.
 */
enum Band: string
{
    case Light = 'light';
    case Medium = 'medium';
    case Heavy = 'heavy';
    case ExtraHeavy = 'extra_heavy';

    /** Harder bands rank higher. */
    public function rank(): int
    {
        return match ($this) {
            self::Light      => 1,
            self::Medium     => 2,
            self::Heavy      => 3,
            self::ExtraHeavy => 4,
        };
    }
}
