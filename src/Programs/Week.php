<?php

declare(strict_types=1);

namespace Yoked\Programs;

/**
 * One week of the scheme: what it is called, how hard it goes, and whether it is lighter.
 *
 * Lifting: a slot's `rir` is its effort in the hardest week, raised to this week's floor.
 * Cardio days: a slot is written as the hardest week does it, and builds towards it by
 * `cardioStep` steps: a round of intervals, or a tenth of the time, each.
 */
final readonly class Week
{
    public function __construct(
        public int $number,
        public string $label,
        public string $note,
        public int $rirFloor,
        public bool $deload,
        /** Steps short of the hardest week, for cardio days. */
        public int $cardioStep = 0,
        public string $cardioNote = '',
    ) {
    }

    /** Sets this week, from the slot's sets: about two thirds in a lighter week, never under 1. */
    public function sets(int $sets): int
    {
        return $this->deload ? max(1, (int) round($sets * 2 / 3)) : $sets;
    }

    /** Reps in reserve this week: the slot's target, eased to this week's floor. */
    public function rir(?int $rir): ?int
    {
        return $rir === null ? null : max($rir, $this->rirFloor);
    }

    /**
     * A cardio day's exercise this week, from the hardest week's as written. Intervals (more than
     * one set) build by a round a week, down to no fewer than 2; steady work by a tenth of its
     * time. A lighter week does about two thirds of the rounds, or 70% of the time.
     *
     * @return array{sets: int, min: int, max: int}
     */
    public function cardio(int $sets, Unit $unit, int $min, int $max): array
    {
        if ($sets > 1) {
            $sets = $this->deload ? max(1, (int) round($sets * 2 / 3)) : max(min(2, $sets), $sets - $this->cardioStep);
            return ['sets' => $sets, 'min' => $min, 'max' => $max];
        }
        if ($unit !== Unit::Seconds) {
            return ['sets' => $sets, 'min' => $min, 'max' => $max];
        }
        $scale = $this->deload ? 0.7 : 1 - 0.1 * $this->cardioStep;
        return ['sets' => $sets, 'min' => self::seconds($min * $scale), 'max' => self::seconds($max * $scale)];
    }

    /** To the minute from five minutes up, otherwise to 5 seconds; never under 30 seconds. */
    private static function seconds(float $seconds): int
    {
        $rounded = $seconds >= 300 ? round($seconds / 60) * 60 : round($seconds / 5) * 5;
        return max(30, (int) $rounded);
    }
}
