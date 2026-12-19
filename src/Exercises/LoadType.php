<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/**
 * What the log screen asks for.
 *
 * `band` is a band as the resistance: the set records which band (light to extra heavy), not a
 * weight. `assisted` is help taken off the body's weight: a weight on an assisted machine, or the
 * band that helps on a band-assisted exercise. Less help is progress.
 */
enum LoadType: string
{
    case Weight = 'weight';
    case Bodyweight = 'bodyweight';
    case Band = 'band';
    case Assisted = 'assisted';
    case Time = 'time';
    case Distance = 'distance';
}
