<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/**
 * What kind of exercise it is. Programs use strength, core and cardio; mobility is for warm-ups and
 * activity for things logged but never prescribed (sports, chores).
 */
enum Category: string
{
    case Strength = 'strength';
    case Core = 'core';
    case Cardio = 'cardio';
    case Mobility = 'mobility';
    case Activity = 'activity';
}
