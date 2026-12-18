<?php

declare(strict_types=1);

namespace Yoked\Programs;

/**
 * What a slot's target range counts, decided by the exercise's load type.
 */
enum Unit: string
{
    case Reps = 'reps';
    case Seconds = 'seconds';
    case Metres = 'metres';

    public static function forLoadType(string $loadType): self
    {
        return match ($loadType) {
            'time'     => self::Seconds,
            'distance' => self::Metres,
            default    => self::Reps,
        };
    }

    /**
     * The allowed target range.
     *
     * @return array{int, int}
     */
    public function range(bool $cardio): array
    {
        return match ($this) {
            self::Reps    => [1, 30],
            self::Seconds => $cardio ? [30, 3600] : [10, 180],
            self::Metres  => [10, 400],
        };
    }

    /** Seconds one set takes, for the time estimate. Metres are walked at about a metre a second. */
    public function workSeconds(int $targetMax): int
    {
        return match ($this) {
            self::Reps    => Rules::REP_SET_SECONDS,
            self::Seconds => $targetMax,
            self::Metres  => $targetMax,
        };
    }
}
