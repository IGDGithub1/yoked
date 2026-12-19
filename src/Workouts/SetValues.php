<?php

declare(strict_types=1);

namespace Yoked\Workouts;

use Yoked\Quiz\WeightUnit;

/**
 * The numbers of one logged set. Which of them are filled in depends on the exercise's SetKind;
 * check() refuses anything else, so a set never holds a number its exercise does not ask for.
 */
final readonly class SetValues
{
    public const int MAX_REPS = 100;
    public const int MAX_HOLD_SECONDS = 600;
    public const int MAX_CARDIO_SECONDS = 10800;
    public const int MAX_METRES = 1000;
    /** Reps left is asked as 0, 1, 2, 3 or 4+; 4 stands for four or more. */
    public const int MAX_RIR = 4;
    private const float KG_PER_LB = 0.45359237;

    public function __construct(
        public ?float $weight = null,
        public ?WeightUnit $unit = null,
        public ?Band $band = null,
        public ?int $reps = null,
        public ?int $seconds = null,
        public ?int $metres = null,
        public ?int $rir = null,
    ) {
    }

    /** The most a weight may be, in its unit. */
    public static function maxWeight(WeightUnit $unit): int
    {
        return $unit === WeightUnit::Kilograms ? 700 : 1500;
    }

    /**
     * The values of a set as sent by the app, checked against what its exercise asks for.
     *
     * @param array<string, mixed> $input weight, unit, band, reps, seconds, metres, rir
     * @return self|string the values, or a plain sentence saying what is wrong
     */
    public static function check(SetKind $kind, array $input): self|string
    {
        $weight = null;
        $unit = null;
        $band = null;
        $reps = null;
        $seconds = null;
        $metres = null;
        $rir = null;

        $fields = [
            'weight'  => [$kind->weight(), 'a weight'],
            'unit'    => [$kind->weight(), 'a weight'],
            'band'    => [$kind->band(), 'a band'],
            'reps'    => [$kind->reps(), 'reps'],
            'seconds' => [$kind->seconds(), 'a time'],
            'metres'  => [$kind->metres(), 'a distance'],
            'rir'     => [$kind->reps(), 'reps left'],
        ];
        foreach ($fields as $field => [$asked, $words]) {
            if (!$asked && ($input[$field] ?? null) !== null) {
                return "This exercise does not record {$words}.";
            }
        }

        if ($kind->weight()) {
            $unit = is_string($input['unit'] ?? null) ? WeightUnit::tryFrom($input['unit']) : null;
            if ($unit === null) {
                return 'Say whether the weight is in lb or kg.';
            }
            $value = $input['weight'] ?? null;
            $max = self::maxWeight($unit);
            if (!is_int($value) && !is_float($value) || $value < 0 || $value > $max
                || abs(round($value * 100) - $value * 100) > 1e-6) {
                return "Enter a weight from 0 to {$max} {$unit->value}, with at most two decimals.";
            }
            $weight = (float) $value;
        }
        if ($kind->band()) {
            $band = is_string($input['band'] ?? null) ? Band::tryFrom($input['band']) : null;
            if ($band === null) {
                return 'Choose the band: light, medium, heavy or extra heavy.';
            }
        }
        if ($kind->reps()) {
            $reps = self::whole($input['reps'] ?? null, 0, self::MAX_REPS);
            if ($reps === null) {
                return 'Enter the reps, from 0 to ' . self::MAX_REPS . '.';
            }
            if (($input['rir'] ?? null) !== null) {
                $rir = self::whole($input['rir'], 0, self::MAX_RIR);
                if ($rir === null) {
                    return 'Reps left is 0, 1, 2, 3 or 4 or more.';
                }
            }
        }
        if ($kind->seconds()) {
            $seconds = self::whole($input['seconds'] ?? null, 1, $kind->maxSeconds());
            if ($seconds === null) {
                return $kind === SetKind::Cardio
                    ? 'Enter a time of up to 3 hours.'
                    : 'Enter a time of up to 10 minutes.';
            }
        }
        if ($kind->metres()) {
            $metres = self::whole($input['metres'] ?? null, 1, self::MAX_METRES);
            if ($metres === null) {
                return 'Enter a distance from 1 to ' . self::MAX_METRES . ' metres.';
            }
        }
        return new self($weight, $unit, $band, $reps, $seconds, $metres, $rir);
    }

    /** @param array<string, mixed> $row a workout_sets row */
    public static function fromRow(array $row): self
    {
        $int = static fn(mixed $v): ?int => $v === null ? null : (int) $v;
        return new self(
            weight: $row['weight'] === null ? null : (float) $row['weight'],
            unit: $row['weight_unit'] === null ? null : WeightUnit::from((string) $row['weight_unit']),
            band: $row['band'] === null ? null : Band::from((string) $row['band']),
            reps: $int($row['reps']),
            seconds: $int($row['seconds']),
            metres: $int($row['metres']),
            rir: $int($row['rir']),
        );
    }

    /** The weight in kilograms, for comparing sets logged in different units. */
    public function kilograms(): ?float
    {
        if ($this->weight === null || $this->unit === null) {
            return null;
        }
        return $this->unit === WeightUnit::Pounds ? $this->weight * self::KG_PER_LB : $this->weight;
    }

    /** @return array{weight: float|null, unit: string|null, band: string|null, reps: int|null, seconds: int|null, metres: int|null, rir: int|null} */
    public function toArray(): array
    {
        return [
            'weight'  => $this->weight,
            'unit'    => $this->unit?->value,
            'band'    => $this->band?->value,
            'reps'    => $this->reps,
            'seconds' => $this->seconds,
            'metres'  => $this->metres,
            'rir'     => $this->rir,
        ];
    }

    private static function whole(mixed $value, int $min, int $max): ?int
    {
        return is_int($value) && $value >= $min && $value <= $max ? $value : null;
    }
}
