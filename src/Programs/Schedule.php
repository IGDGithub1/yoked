<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Quiz\DayRule;
use Yoked\Quiz\Weekday;

/**
 * Which days a program's sessions go on.
 *
 * No days picked means any day. With days picked, the rule says how strictly to keep to them:
 * - only: nothing goes on another day;
 * - mostly: training days stay on the picked days; optional extras may go on another day;
 * - any: picked days come first, but training days may move to another day for better rest.
 *
 * Training days are spread out so as few as possible fall back to back (Sunday to Monday counts)
 * and no long run of days builds up. Sessions are then ordered over those days so the same
 * muscle groups are not trained on consecutive days where it can be avoided. Optional easy cardio
 * sessions and the bonus session go on days left over, picked days first.
 */
final class Schedule
{
    /** Days to use when the person has no preference. */
    private const array DEFAULTS = [
        1 => [1],
        2 => [1, 4],
        3 => [1, 3, 5],
        4 => [1, 2, 4, 5],
        5 => [1, 2, 3, 5, 6],
        6 => [1, 2, 3, 4, 5, 6],
        7 => [1, 2, 3, 4, 5, 6, 7],
    ];

    /**
     * ISO day numbers the person can train on: the days they picked, or every day.
     *
     * @param list<Weekday> $picked
     * @return list<int>
     */
    public static function available(array $picked): array
    {
        $days = array_values(array_unique(array_map(static fn(Weekday $d): int => $d->iso(), $picked)));
        sort($days);
        return $days === [] ? range(1, 7) : $days;
    }

    /**
     * ISO day numbers (1 = Monday) for $count training days.
     *
     * Unless any day may be used, the quiz makes sure enough days are picked. Answers saved before
     * it checked may have fewer: those days are all kept and the rest added, as far from them as
     * they can be.
     *
     * @param list<Weekday> $preferred
     * @return list<int>
     */
    public static function trainingDays(int $count, array $preferred, DayRule $rule = DayRule::Only): array
    {
        $preferred = array_values(array_unique(array_map(static fn(Weekday $d): int => $d->iso(), $preferred)));
        sort($preferred);
        if ($preferred === []) {
            return self::DEFAULTS[$count];
        }
        if ($rule === DayRule::Any) {
            return self::anyDays($count, $preferred);
        }
        if (count($preferred) === $count) {
            return $preferred;
        }
        // More preferred days than sessions: choose among them. Fewer: keep them all and add.
        $pool = count($preferred) > $count ? $preferred : range(1, 7);
        $must = count($preferred) > $count ? [] : $preferred;

        $best = null;
        $bestScore = null;
        foreach (self::subsets($pool, $count) as $days) {
            if (array_diff($must, $days) !== []) {
                continue;
            }
            $score = self::spread($days);
            if ($bestScore === null || $score < $bestScore) {
                $best = $days;
                $bestScore = $score;
            }
        }
        return $best ?? self::DEFAULTS[$count];
    }

    /**
     * Put sessions on days. $groups lists, for each session, the muscle groups it trains
     * directly. Returns the day for each session, by the session's index.
     *
     * @param list<int> $days ISO day numbers, ascending, one per session
     * @param list<list<string>> $groups
     * @return list<int>
     */
    public static function assign(array $days, array $groups): array
    {
        $n = count($days);
        $best = range(0, $n - 1);
        $bestCost = PHP_INT_MAX;
        // At most 6 sessions: 720 orders. The first order with the lowest cost wins, and the
        // sessions' own order comes first, so ties keep it.
        foreach (self::permutations(range(0, $n - 1)) as $order) {
            $cost = 0;
            for ($i = 0; $i < $n; $i++) {
                $next = ($i + 1) % $n;
                if ($n > 1 && self::gap($days[$i], $days[$next]) === 1) {
                    $cost += count(array_intersect($groups[$order[$i]], $groups[$order[$next]]));
                }
            }
            if ($cost < $bestCost) {
                $best = $order;
                $bestCost = $cost;
            }
        }
        $assigned = [];
        foreach ($best as $position => $session) {
            $assigned[$session] = $days[$position];
        }
        ksort($assigned);
        return array_values($assigned);
    }

    /**
     * Days for up to $count optional cardio sessions, from the available days without training:
     * picked days first, then as far apart as possible, then away from training days.
     *
     * @param list<int> $training
     * @param list<int> $available
     * @param list<int> $preferred days picked, when $available goes beyond them
     * @return list<int>
     */
    public static function cardioDays(int $count, array $training, array $available, array $preferred = []): array
    {
        $free = array_values(array_diff($available, $training));
        if ($count <= 0 || $free === []) {
            return [];
        }
        $best = null;
        $bestScore = null;
        foreach (self::subsets($free, min($count, count($free))) as $days) {
            $unpicked = $preferred === [] ? 0 : count(array_diff($days, $preferred));
            $score = [$unpicked, -self::minGap($days), -self::distanceFrom($days, $training)];
            if ($bestScore === null || $score < $bestScore) {
                $best = $days;
                $bestScore = $score;
            }
        }
        return $best ?? [];
    }

    /**
     * A day for the bonus session: not one already taken, a picked day if there is one, and as
     * far from the training days as it can be. Null if every day is taken.
     *
     * @param list<int> $training
     * @param list<int> $taken every day with a session, training or optional
     * @param list<int> $preferred days picked; none means any
     */
    public static function bonusDay(array $training, array $taken, array $preferred): ?int
    {
        $best = null;
        $bestScore = null;
        foreach (array_diff(range(1, 7), $taken) as $day) {
            $score = [$preferred === [] || in_array($day, $preferred, true) ? 0 : 1, -self::distanceFrom([$day], $training)];
            if ($bestScore === null || $score < $bestScore) {
                $best = $day;
                $bestScore = $score;
            }
        }
        return $best;
    }

    /**
     * $count days from the whole week, picked days first: a day off the picked list costs as much
     * as one pair of sessions back to back, so a session moves only to avoid more of them.
     *
     * @param list<int> $preferred
     * @return list<int>
     */
    private static function anyDays(int $count, array $preferred): array
    {
        $best = self::DEFAULTS[$count];
        $bestScore = null;
        foreach (self::subsets(range(1, 7), $count) as $days) {
            $unpicked = count(array_diff($days, $preferred));
            [$adjacent, $run, $minGap, $maxGap] = self::spread($days);
            $score = [$adjacent + $unpicked, $unpicked, $run, $minGap, $maxGap];
            if ($bestScore === null || $score < $bestScore) {
                $best = $days;
                $bestScore = $score;
            }
        }
        return $best;
    }

    /**
     * Lower is better: back-to-back pairs, then the longest run of days in a row, then the
     * smallest gap (larger is better), then the largest gap (smaller is better).
     *
     * @param list<int> $days
     * @return array{int, int, int, int}
     */
    private static function spread(array $days): array
    {
        $n = count($days);
        $gaps = [7];
        for ($i = 0; $i < $n; $i++) {
            $gaps[$i] = self::gap($days[$i], $days[($i + 1) % $n]);
        }
        $adjacent = count(array_filter($gaps, static fn(int $g): bool => $g === 1));
        return [$adjacent, self::longestRun($days), -min($gaps), max($gaps)];
    }

    /**
     * The most days in a row, around the week (Sunday runs into Monday).
     *
     * @param list<int> $days
     */
    private static function longestRun(array $days): int
    {
        if (count($days) >= 7) {
            return 7;
        }
        $on = array_fill_keys($days, true);
        $longest = 0;
        foreach ($days as $day) {
            $previous = $day === 1 ? 7 : $day - 1;
            if (isset($on[$previous])) {
                continue; // Not the start of a run.
            }
            $length = 0;
            for ($d = $day; isset($on[$d]) && $length < 7; $d = $d === 7 ? 1 : $d + 1) {
                $length++;
            }
            $longest = max($longest, $length);
        }
        return $longest;
    }

    /** @param list<int> $days */
    private static function minGap(array $days): int
    {
        $n = count($days);
        if ($n < 2) {
            return 7;
        }
        $min = 7;
        for ($i = 0; $i < $n; $i++) {
            $min = min($min, self::gap($days[$i], $days[($i + 1) % $n]));
        }
        return $min;
    }

    /**
     * Sum, over $days, of the distance to the nearest of $others.
     *
     * @param list<int> $days
     * @param list<int> $others
     */
    private static function distanceFrom(array $days, array $others): int
    {
        if ($others === []) {
            return 0;
        }
        $total = 0;
        foreach ($days as $day) {
            $nearest = 7;
            foreach ($others as $other) {
                $nearest = min($nearest, self::gap($day, $other), self::gap($other, $day));
            }
            $total += $nearest;
        }
        return $total;
    }

    /** Days from $a forward to $b, around the week: Sunday (7) to Monday (1) is 1. */
    private static function gap(int $a, int $b): int
    {
        $gap = ($b - $a + 7) % 7;
        return $gap === 0 ? 7 : $gap;
    }

    /**
     * Ascending subsets of $items of size $k, in lexicographic order.
     *
     * @param list<int> $items
     * @return \Generator<list<int>>
     */
    private static function subsets(array $items, int $k, int $start = 0): \Generator
    {
        if ($k === 0) {
            yield [];
            return;
        }
        for ($i = $start; $i <= count($items) - $k; $i++) {
            foreach (self::subsets($items, $k - 1, $i + 1) as $rest) {
                yield [$items[$i], ...$rest];
            }
        }
    }

    /**
     * @param list<int> $items
     * @return \Generator<list<int>>
     */
    private static function permutations(array $items): \Generator
    {
        if (count($items) <= 1) {
            yield $items;
            return;
        }
        foreach ($items as $i => $item) {
            $rest = $items;
            unset($rest[$i]);
            foreach (self::permutations(array_values($rest)) as $perm) {
                yield [$item, ...$perm];
            }
        }
    }
}
