<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/**
 * The movement pattern, which groups exercises that can stand in for each other.
 */
enum Pattern: string
{
    case Squat = 'squat';
    case Hinge = 'hinge';
    case Lunge = 'lunge';
    case HorizontalPush = 'horizontal_push';
    case VerticalPush = 'vertical_push';
    case HorizontalPull = 'horizontal_pull';
    case VerticalPull = 'vertical_pull';
    case Isolation = 'isolation';
    case Carry = 'carry';
    case Flexion = 'flexion';
    case Extension = 'extension';
    /** Twisting the trunk under load, such as a Russian twist or a woodchop. */
    case Rotation = 'rotation';
    case AntiExtension = 'anti_extension';
    case AntiLateralFlexion = 'anti_lateral_flexion';
    case AntiRotation = 'anti_rotation';
    case Plyometric = 'plyometric';
    case Cardio = 'cardio';
    case Other = 'other';
}
