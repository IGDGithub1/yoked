<?php

declare(strict_types=1);

namespace Yoked\Workouts;

/**
 * "Best yet": a set that no earlier set of the same exercise matches or beats on every count
 * that matters for its kind. More weight for at least as many reps, or more reps with at least
 * as much weight, is a best; so is a longer hold, or less help on an assisted exercise. The
 * first time an exercise is done there is nothing to beat, so nothing is a best.
 *
 * The app shows the badge as a set is logged, from the frontier this class gives it, so its copy
 * of covers() must agree with this one.
 */
final class Best
{
    /** Kilograms that count as the same weight, after converting between units. */
    private const float SAME_KG = 0.01;

    /** @param list<SetValues> $earlier sets of the same exercise logged before $set */
    public static function isBest(SetKind $kind, SetValues $set, array $earlier): bool
    {
        if ($earlier === [] || !$kind->hasBests() || $kind->reps() && $set->reps === 0) {
            return false;
        }
        foreach ($earlier as $other) {
            if (self::covers($kind, $other, $set)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether $earlier matches or beats $set on every count. A value missing from either set
     * (an exercise whose kind changed, say) never covers.
     */
    public static function covers(SetKind $kind, SetValues $earlier, SetValues $set): bool
    {
        $atLeast = static fn(int|float|null $a, int|float|null $b, float $slack = 0.0): bool
            => $a !== null && $b !== null && $a >= $b - $slack;
        $atMost = static fn(int|float|null $a, int|float|null $b, float $slack = 0.0): bool
            => $a !== null && $b !== null && $a <= $b + $slack;

        return match ($kind) {
            SetKind::WeightReps   => $atLeast($earlier->kilograms(), $set->kilograms(), self::SAME_KG) && $atLeast($earlier->reps, $set->reps),
            SetKind::BandReps     => $atLeast($earlier->band?->rank(), $set->band?->rank()) && $atLeast($earlier->reps, $set->reps),
            SetKind::Reps         => $atLeast($earlier->reps, $set->reps),
            SetKind::AssistWeight => $atMost($earlier->kilograms(), $set->kilograms(), self::SAME_KG) && $atLeast($earlier->reps, $set->reps),
            SetKind::AssistBand   => $atMost($earlier->band?->rank(), $set->band?->rank()) && $atLeast($earlier->reps, $set->reps),
            SetKind::Hold         => $atLeast($earlier->seconds, $set->seconds),
            SetKind::Carry        => $atLeast($earlier->kilograms(), $set->kilograms(), self::SAME_KG) && $atLeast($earlier->metres, $set->metres),
            SetKind::Cardio       => true,
        };
    }

    /**
     * The sets no other set covers: all the app needs to tell whether a new set is a best.
     *
     * @param list<SetValues> $sets
     * @return list<SetValues>
     */
    public static function frontier(SetKind $kind, array $sets): array
    {
        if (!$kind->hasBests()) {
            return [];
        }
        $kept = [];
        foreach ($sets as $i => $set) {
            $covered = false;
            foreach ($sets as $j => $other) {
                // Of two equal sets, keep the first.
                if ($i !== $j && self::covers($kind, $other, $set) && (!self::covers($kind, $set, $other) || $j < $i)) {
                    $covered = true;
                    break;
                }
            }
            if (!$covered) {
                $kept[] = $set;
            }
        }
        return $kept;
    }

    /**
     * The one set to show as "your best": the most weight (then the most reps), the hardest
     * band, the least help, the longest hold, or the heaviest carry.
     *
     * @param list<SetValues> $sets
     */
    public static function top(SetKind $kind, array $sets): ?SetValues
    {
        if (!$kind->hasBests() || $sets === []) {
            return null;
        }
        $score = static fn(SetValues $s): array => match ($kind) {
            SetKind::WeightReps   => [$s->kilograms() ?? -1, $s->reps ?? -1],
            SetKind::BandReps     => [$s->band?->rank() ?? -1, $s->reps ?? -1],
            SetKind::Reps         => [$s->reps ?? -1, 0],
            SetKind::AssistWeight => [-($s->kilograms() ?? PHP_INT_MAX), $s->reps ?? -1],
            SetKind::AssistBand   => [-($s->band?->rank() ?? PHP_INT_MAX), $s->reps ?? -1],
            SetKind::Hold         => [$s->seconds ?? -1, 0],
            SetKind::Carry        => [$s->kilograms() ?? -1, $s->metres ?? -1],
            SetKind::Cardio       => [0, 0],
        };
        $best = $sets[0];
        foreach ($sets as $set) {
            if ($score($set) > $score($best)) {
                $best = $set;
            }
        }
        return $best;
    }
}
