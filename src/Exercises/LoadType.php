<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/**
 * What the log screen asks for. `assisted` is weight taken off, as on an assisted pull-up machine.
 */
enum LoadType: string
{
    case Weight = 'weight';
    case Bodyweight = 'bodyweight';
    case Assisted = 'assisted';
    case Time = 'time';
    case Distance = 'distance';
}
