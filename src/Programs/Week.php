<?php

declare(strict_types=1);

namespace Yoked\Programs;

/** One week of the scheme: what it is called, how hard it goes, and whether it is lighter. */
final readonly class Week
{
    public function __construct(
        public int $number,
        public string $label,
        public string $note,
        public int $rirFloor,
        public bool $deload,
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
}
