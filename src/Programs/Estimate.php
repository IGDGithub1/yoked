<?php

declare(strict_types=1);

namespace Yoked\Programs;

/**
 * How long a session takes, by a fixed formula the program checks and the app shows.
 *
 * Warm-up (training sessions only: easy cardio is its own warm-up), then for each exercise: setting up, its sets, and the rest between them. Exercises in
 * a superset are done back to back, so the group rests once between rounds: (the most sets in
 * the group - 1) x (the longest rest in the group).
 */
final class Estimate
{
    /**
     * @param list<array{sets: int, unit: Unit, max: int, rest: int, superset: string|null}> $slots
     */
    public static function seconds(array $slots, bool $warmUp = true): int
    {
        $total = $warmUp ? Rules::WARM_UP_SECONDS : 0;
        /** @var array<string, array{sets: int, rest: int}> $groups */
        $groups = [];
        foreach ($slots as $slot) {
            $total += Rules::SETUP_SECONDS + $slot['sets'] * $slot['unit']->workSeconds($slot['max']);
            if ($slot['superset'] === null) {
                $total += max(0, $slot['sets'] - 1) * $slot['rest'];
                continue;
            }
            $group = $groups[$slot['superset']] ?? ['sets' => 0, 'rest' => 0];
            $groups[$slot['superset']] = [
                'sets' => max($group['sets'], $slot['sets']),
                'rest' => max($group['rest'], $slot['rest']),
            ];
        }
        foreach ($groups as $group) {
            $total += max(0, $group['sets'] - 1) * $group['rest'];
        }
        return $total;
    }

    /** To the nearest 5 minutes, as the app shows it. */
    public static function minutes(int $seconds): int
    {
        return (int) (round($seconds / 300) * 5);
    }
}
