<?php

declare(strict_types=1);

namespace Yoked\Workouts;

/**
 * What a logged set records, decided by the exercise: its load type, its category and its
 * equipment. The app draws the set's controls from it, and the server checks a set against it.
 */
enum SetKind: string
{
    /** A weight and reps: barbells, dumbbells, cables, machines, medicine balls. */
    case WeightReps = 'weight_reps';
    /** Which band, and reps. */
    case BandReps = 'band_reps';
    /** Reps alone: bodyweight exercises. */
    case Reps = 'reps';
    /** How much an assisted machine helps, as a weight, and reps. Less help is progress. */
    case AssistWeight = 'assist_weight';
    /** The band that helps, and reps. A lighter band is progress. */
    case AssistBand = 'assist_band';
    /** A hold, in seconds: planks, wall sits. */
    case Hold = 'hold';
    /** Cardio, in seconds; each interval round is a set. */
    case Cardio = 'cardio';
    /** A carry: the weight in each hand, and metres. */
    case Carry = 'carry';

    /** @param list<string> $equipment */
    public static function for(string $loadType, string $category, array $equipment): self
    {
        return match ($loadType) {
            'band'       => self::BandReps,
            'bodyweight' => self::Reps,
            'assisted'   => in_array('assisted_machine', $equipment, true) ? self::AssistWeight : self::AssistBand,
            'time'       => $category === 'cardio' ? self::Cardio : self::Hold,
            'distance'   => self::Carry,
            default      => self::WeightReps,
        };
    }

    public function weight(): bool
    {
        return in_array($this, [self::WeightReps, self::AssistWeight, self::Carry], true);
    }

    public function band(): bool
    {
        return $this === self::BandReps || $this === self::AssistBand;
    }

    public function reps(): bool
    {
        return in_array($this, [self::WeightReps, self::BandReps, self::Reps, self::AssistWeight, self::AssistBand], true);
    }

    public function seconds(): bool
    {
        return $this === self::Hold || $this === self::Cardio;
    }

    public function metres(): bool
    {
        return $this === self::Carry;
    }

    /** The longest a set of this kind may be, in seconds. */
    public function maxSeconds(): int
    {
        return $this === self::Cardio ? SetValues::MAX_CARDIO_SECONDS : SetValues::MAX_HOLD_SECONDS;
    }

    /** Whether a set of this kind can be a "best yet". Cardio time is not a best. */
    public function hasBests(): bool
    {
        return $this !== self::Cardio;
    }

    /**
     * What the weight means, for the words next to the number, or null for kinds without one.
     *
     *   total           barbells and the trap bar, bar included
     *   plates_added    the Smith machine, whose bars weigh different amounts
     *   one_dumbbell    one dumbbell's weight, for exercises with two
     *   one_kettlebell  likewise
     *   per_hand        a carry
     *   ball            a medicine ball
     *   help            an assisted machine's help
     *   machine         the number on the stack, or the plates loaded
     *
     * @param list<string> $equipment
     */
    public function weightMeans(array $equipment): ?string
    {
        $has = static fn(string $item): bool => in_array($item, $equipment, true);
        return match (true) {
            !$this->weight()                         => null,
            $this === self::AssistWeight             => 'help',
            $this === self::Carry                    => 'per_hand',
            $has('smith_machine')                    => 'plates_added',
            $has('barbell') || $has('trap_bar')      => 'total',
            $has('dumbbell')                         => 'one_dumbbell',
            $has('kettlebell')                       => 'one_kettlebell',
            $has('medicine_ball')                    => 'ball',
            default                                  => 'machine',
        };
    }
}
