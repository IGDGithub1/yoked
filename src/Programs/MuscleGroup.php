<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Exercises\Muscle;
use Yoked\Quiz\Focus;

/**
 * The groups weekly volume is counted in.
 *
 * Every group has an upper limit. Only the big six have a lower one: arms, calves and core get
 * enough work from the other exercises, or are left to taste.
 */
enum MuscleGroup: string
{
    case Chest = 'chest';
    case Back = 'back';
    case Shoulders = 'shoulders';
    case Quadriceps = 'quadriceps';
    case Hamstrings = 'hamstrings';
    case Glutes = 'glutes';
    case Biceps = 'biceps';
    case Triceps = 'triceps';
    case Calves = 'calves';
    case Core = 'core';

    public function label(): string
    {
        return match ($this) {
            self::Chest      => 'chest',
            self::Back       => 'back',
            self::Shoulders  => 'shoulders',
            self::Quadriceps => 'quadriceps',
            self::Hamstrings => 'hamstrings',
            self::Glutes     => 'glutes',
            self::Biceps     => 'biceps',
            self::Triceps    => 'triceps',
            self::Calves     => 'calves',
            self::Core       => 'core',
        };
    }

    /** @return list<Muscle> */
    public function muscles(): array
    {
        return match ($this) {
            self::Chest      => [Muscle::Chest],
            self::Back       => [Muscle::Lats, Muscle::MiddleBack, Muscle::Traps],
            self::Shoulders  => [Muscle::Shoulders],
            self::Quadriceps => [Muscle::Quadriceps],
            self::Hamstrings => [Muscle::Hamstrings],
            self::Glutes     => [Muscle::Glutes],
            self::Biceps     => [Muscle::Biceps],
            self::Triceps    => [Muscle::Triceps],
            self::Calves     => [Muscle::Calves],
            self::Core       => [Muscle::Abdominals, Muscle::LowerBack],
        };
    }

    public function hasLowerLimit(): bool
    {
        return !in_array($this, [self::Biceps, self::Triceps, self::Calves, self::Core], true);
    }

    public static function of(string $muscle): ?self
    {
        foreach (self::cases() as $group) {
            foreach ($group->muscles() as $m) {
                if ($m->value === $muscle) {
                    return $group;
                }
            }
        }
        return null;
    }

    /** @return list<self> */
    public static function forFocus(Focus $focus): array
    {
        return match ($focus) {
            Focus::Chest     => [self::Chest],
            Focus::Back      => [self::Back],
            Focus::Shoulders => [self::Shoulders],
            Focus::Arms      => [self::Biceps, self::Triceps],
            Focus::Glutes    => [self::Glutes],
            Focus::Legs      => [self::Quadriceps, self::Hamstrings, self::Calves],
            Focus::Core      => [self::Core],
        };
    }
}
