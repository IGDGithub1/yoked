<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Exercises\Category;
use Yoked\Exercises\Equipment;
use Yoked\Exercises\LoadType;
use Yoked\Exercises\Pattern;
use Yoked\Quiz\Goal;

/**
 * How hard each set goes, on top of the week's effort (Week::rir). Two rules from the owner's
 * review of step 2:
 *
 * - **Free weights stop short.** On a barbell, dumbbells, a kettlebell, a trap bar or the Smith
 *   machine, a set never goes to failure: the last grinding rep is where form breaks. At least
 *   1 rep is left, even when the coach wrote 0.
 * - **Machines and cables go all out on the last set,** for the muscle and tone goals, from week 2
 *   (week 1 finds the weights) and never in a lighter week. Failure there is safe, and it is where
 *   going to failure pays off. Not for the big machine squats and hinges (leg press, hack squat,
 *   hip thrust, pull-through), nor for core work. The other sets keep the week's effort.
 */
final class Effort
{
    /** Equipment where a set stops short of failure. */
    private const array FREE_WEIGHTS = [
        Equipment::Barbell,
        Equipment::Dumbbell,
        Equipment::Kettlebell,
        Equipment::TrapBar,
        Equipment::SmithMachine,
    ];

    /** Machines and cables: the weight is guided, so a failed rep is safe. */
    private const array GUIDED = [
        Equipment::CableTower,
        Equipment::Selectorized,
        Equipment::PlateLoaded,
        Equipment::LegPress,
        Equipment::HackSquat,
        Equipment::AssistedMachine,
    ];

    /**
     * Reps in reserve this week for an exercise with this equipment.
     *
     * @param list<Equipment> $equipment
     */
    public static function rir(?int $rir, Week $week, array $equipment): ?int
    {
        $rir = $week->rir($rir);
        if ($rir === null) {
            return null;
        }
        return self::any($equipment, self::FREE_WEIGHTS) ? max(1, $rir) : $rir;
    }

    /**
     * Whether the last set of an exercise goes to failure this week.
     *
     * @param list<Equipment> $equipment
     */
    public static function lastSetAllOut(
        ?Goal $goal,
        Week $week,
        ?int $rir,
        Category $category,
        Pattern $pattern,
        LoadType $load,
        array $equipment,
    ): bool {
        return in_array($goal, [Goal::Muscle, Goal::Tone], true)
            && $week->number >= 2
            && !$week->deload
            && $rir !== null
            && $category === Category::Strength
            && !in_array($pattern, [Pattern::Squat, Pattern::Hinge], true)
            && in_array($load, [LoadType::Weight, LoadType::Assisted], true)
            && !self::any($equipment, self::FREE_WEIGHTS)
            && self::any($equipment, self::GUIDED);
    }

    /**
     * @param list<Equipment> $equipment
     * @param list<Equipment> $of
     */
    private static function any(array $equipment, array $of): bool
    {
        foreach ($equipment as $item) {
            if (in_array($item, $of, true)) {
                return true;
            }
        }
        return false;
    }
}
