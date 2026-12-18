<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Quiz\Experience;

/**
 * How the four weeks build, chosen by experience. Week 1 is calibration in every scheme: weights
 * are picked so the target reps leave a few in reserve.
 *
 * A slot's `rir` is its effort in the hardest week; each week raises it to at least its floor.
 * Cardio and timed work without a reps-in-reserve target are the same every week, apart from a
 * lighter week's fewer sets.
 */
final class WeekScheme
{
    /** @return list<Week> */
    public static function for(Experience $experience): array
    {
        if ($experience === Experience::Beginner) {
            return [
                new Week(1, 'Learn the movements', 'Pick weights you could lift for 3 more reps. Get the form right first.', 3, false),
                new Week(2, 'Build', 'Add a little weight or a rep where last week felt easy. Stop with 2 reps left.', 2, false),
                new Week(3, 'Build', 'Keep adding a little where you can. Stop with 2 reps left.', 2, false),
                new Week(4, 'Push a little', 'Your hardest week: stop with 1 or 2 reps left.', 1, false),
            ];
        }
        return [
            new Week(1, 'Calibrate', 'Find your working weights: stop each set with 3 reps left.', 3, false),
            new Week(2, 'Build', 'Add weight or reps from last week. Stop with 2 reps left.', 2, false),
            new Week(3, 'Push', 'Your hardest week: stop each set with 1 rep left, or 0 where the exercise says so.', 1, false),
            new Week(4, 'Lighter week', 'About two thirds of the sets, with 3 reps left. Recover before the next block.', 3, true),
        ];
    }
}
