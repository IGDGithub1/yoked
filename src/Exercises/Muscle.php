<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/**
 * Muscle groups, used for an exercise's main muscle and its secondary ones.
 */
enum Muscle: string
{
    case Quadriceps = 'quadriceps';
    case Hamstrings = 'hamstrings';
    case Glutes = 'glutes';
    case Calves = 'calves';
    case Adductors = 'adductors';
    case Abductors = 'abductors';
    case Chest = 'chest';
    case Lats = 'lats';
    case MiddleBack = 'middle_back';
    case LowerBack = 'lower_back';
    case Traps = 'traps';
    case Shoulders = 'shoulders';
    case Biceps = 'biceps';
    case Triceps = 'triceps';
    case Forearms = 'forearms';
    case Abdominals = 'abdominals';
    case Neck = 'neck';
}
