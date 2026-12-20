<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Exercises\Equipment;
use Yoked\Exercises\Muscle;

/**
 * The cardio machine for a session's five-minute warm-up (Rules::WARM_UP_SECONDS), picked by code
 * from the machines the person ticked, so a program already under way gets one too.
 *
 * A cardio session warms up on the machine it uses. A lifting session that is mostly legs warms
 * up on a bike, which loosens the knees and hips without impact; any other lifting session on the
 * rower, which works the back and shoulders as well as the legs. Down each list to the first
 * machine the person has; none means a brisk walk (the app says so).
 */
final class WarmUp
{
    /** Each machine's exercise in the library, by slug, and the equipment it is. */
    public const MACHINES = [
        'rower'          => Equipment::Rower,
        'upright-bike'   => Equipment::UprightBike,
        'recumbent-bike' => Equipment::RecumbentBike,
        'elliptical'     => Equipment::Elliptical,
        'treadmill'      => Equipment::Treadmill,
        'stair-machine'  => Equipment::StairMachine,
    ];

    private const LEGS = ['upright-bike', 'recumbent-bike', 'elliptical', 'rower', 'treadmill', 'stair-machine'];

    private const OTHER = ['rower', 'elliptical', 'treadmill', 'upright-bike', 'recumbent-bike', 'stair-machine'];

    private const LOWER = [
        Muscle::Quadriceps, Muscle::Hamstrings, Muscle::Glutes, Muscle::Calves, Muscle::Adductors, Muscle::Abductors,
    ];

    /** Core and cardio count for neither half. */
    private const UPPER = [
        Muscle::Chest, Muscle::Lats, Muscle::MiddleBack, Muscle::Traps, Muscle::Shoulders,
        Muscle::Biceps, Muscle::Triceps, Muscle::Forearms,
    ];

    /**
     * @param list<Equipment> $have the person's equipment, from the answers the program was made from
     * @param list<array{slug: string, muscle: Muscle|null}> $slots the session's exercises, in order, each with its
     *        main muscle (null for cardio)
     * @return string|null the machine's slug, or null when the person has no machine for it
     */
    public static function machine(array $have, bool $cardio, array $slots): ?string
    {
        if ($cardio) {
            // Easy on the machine the session uses. Running, ropes or a pool: a brisk walk.
            foreach ($slots as $slot) {
                if (isset(self::MACHINES[$slot['slug']])) {
                    return $slot['slug'];
                }
            }
            return null;
        }

        $lower = 0;
        $upper = 0;
        foreach ($slots as $slot) {
            $lower += in_array($slot['muscle'], self::LOWER, true) ? 1 : 0;
            $upper += in_array($slot['muscle'], self::UPPER, true) ? 1 : 0;
        }
        // Mostly legs: at least two in three of the exercises that work one half.
        $order = $lower > 0 && $lower >= 2 * $upper ? self::LEGS : self::OTHER;
        foreach ($order as $slug) {
            if (in_array(self::MACHINES[$slug], $have, true)) {
                return $slug;
            }
        }
        return null;
    }
}
