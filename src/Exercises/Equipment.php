<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/**
 * Equipment an exercise needs. An exercise needs everything it lists; none means no equipment.
 */
enum Equipment: string
{
    case Barbell = 'barbell';
    case Rack = 'rack';
    case Bench = 'bench';
    case InclineBench = 'incline_bench';
    case Plate = 'plate';
    case TrapBar = 'trap_bar';
    case Dumbbell = 'dumbbell';
    case Kettlebell = 'kettlebell';
    case ResistanceBand = 'resistance_band';
    case PullUpBar = 'pull_up_bar';
    case DipStation = 'dip_station';
    case Box = 'box';
    case MedicineBall = 'medicine_ball';
    case ExerciseBall = 'exercise_ball';
    case AbWheel = 'ab_wheel';
    case Trx = 'trx';
    case JumpRope = 'jump_rope';
    case FoamRoller = 'foam_roller';
    case CableTower = 'cable_tower';
    case Selectorized = 'selectorized';
    case PlateLoaded = 'plate_loaded';
    case SmithMachine = 'smith_machine';
    case LegPress = 'leg_press';
    case HackSquat = 'hack_squat';
    case AssistedMachine = 'assisted_machine';
    case BackExtBench = 'back_ext_bench';
    case Treadmill = 'treadmill';
    case UprightBike = 'upright_bike';
    case RecumbentBike = 'recumbent_bike';
    case Rower = 'rower';
    case Elliptical = 'elliptical';
    case StairMachine = 'stair_machine';
    case BattleRopes = 'battle_ropes';
    case BalanceBoard = 'balance_board';
    case Dowel = 'dowel';
    case Hurdle = 'hurdle';
    case Cone = 'cone';
    case FurnitureSliders = 'furniture_sliders';
    case GymnasticRings = 'gymnastic_rings';
    case ClimbingRope = 'climbing_rope';
    case HeadHarness = 'head_harness';
    case Pool = 'pool';
}
